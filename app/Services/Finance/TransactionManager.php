<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use App\Support\UserTime;
use Illuminate\Support\Facades\DB;

/**
 * Income, expense and transfer transactions (TXN). Every change runs in one database transaction that
 * locks the affected accounts and cards (sorted), writes the transaction and recalculates their cached
 * balances from the transactions (BalanceService), so a balance can never drift from its transactions.
 *
 * Rules (Schema, transactions; Financial Calculation Rules):
 * - "Paid from / received in" is an account or card that the user owns and has not deleted. Income goes into an
 *   account. An expense comes from an account, a credit or prepaid card, or a debit card (then the card's
 *   linked account is the source and the card is kept for information). A transfer goes from an account to
 *   another account or to a credit or prepaid card (bill payment, top-up); it is never income or expense.
 * - A closed account or a blocked or closed card cannot be chosen for a new entry; existing entries keep it.
 * - Nothing may happen before the opening date of an account (or card) it uses.
 * - Income and expense need a category of the same kind that is not archived; transfers have none.
 * - Only completed entries affect balances and totals; pending ones are shown but not counted.
 */
final class TransactionManager
{
    use Masters;

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly BalanceService $balances,
    ) {}

    /** @param  array<string, mixed>  $data  validated form data */
    public function create(User $owner, array $data): Transaction
    {
        return DB::transaction(function () use ($owner, $data): Transaction {
            $attributes = $this->resolve($owner, $data, null);
            $this->balances->lock(...$this->holdings($attributes));
            $this->assertHoldingsUsable($owner, $attributes, null);

            $transaction = Transaction::newForOwner($owner, $attributes);
            $transaction->reference = $this->references->next($owner, 'TXN');
            $transaction->created_by = $owner->getKey();
            $transaction->save();

            $this->balances->recalculate(...$this->holdings($attributes));
            $this->history->record($owner, 'transactions.created', 'transactions', ucfirst($attributes['type']).' recorded', $transaction);

            return $transaction->refresh();
        });
    }

    public function update(User $actor, Transaction $transaction, array $data): Transaction
    {
        return DB::transaction(function () use ($actor, $transaction, $data): Transaction {
            $attributes = $this->resolve($actor, $data, $transaction);
            [$oldAccounts, $oldCards] = $this->holdings($this->current($transaction));
            [$newAccounts, $newCards] = $this->holdings($attributes);
            $this->balances->lock([...$oldAccounts, ...$newAccounts], [...$oldCards, ...$newCards]);

            $locked = Transaction::query()->ownedBy($actor)->whereKey($transaction->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                throw new FinanceRuleViolation('This transaction no longer exists.');
            }
            $this->assertHoldingsUsable($actor, $attributes, $locked);

            $before = $this->current($locked);
            $changed = $this->changedFields($before, $attributes);
            $locked->fill($attributes);
            $locked->updated_by = $actor->getKey();
            $locked->save();

            $this->balances->recalculate([...$oldAccounts, ...$newAccounts], [...$oldCards, ...$newCards]);
            if ($changed !== []) {
                $this->history->record($actor, 'transactions.updated', 'transactions', 'Transaction edited', $locked, $changed);
            }

            return $locked->refresh();
        });
    }

    public function delete(User $actor, Transaction $transaction): void
    {
        DB::transaction(function () use ($actor, $transaction): void {
            [$accounts, $cards] = $this->holdings($this->current($transaction));
            $this->balances->lock($accounts, $cards);
            $this->lifecycle->softDelete($actor, $transaction, 'transactions', 'this transaction', 'Remove those links first.',
                afterChange: fn () => $this->balances->recalculate($accounts, $cards));
        });
    }

    public function restore(User $actor, Transaction $transaction): void
    {
        DB::transaction(function () use ($actor, $transaction): void {
            [$accounts, $cards] = $this->holdings($this->current($transaction));
            $this->balances->lock($accounts, $cards);
            $this->lifecycle->restore($actor, $transaction, 'transactions', 'this transaction',
                beforeRestore: function () use ($actor, $transaction, $accounts, $cards): void {
                    $missing = [];
                    $accountIds = array_values(array_unique(array_filter($accounts)));
                    if (count($accountIds) > Account::query()->ownedBy($actor)->whereIn('id', $accountIds)->count()) {
                        $missing[] = 'account';
                    }
                    $cardIds = array_values(array_filter([$transaction->source_card_id, $transaction->destination_card_id, $transaction->debit_card_id]));
                    if (count(array_unique($cardIds)) > Card::query()->ownedBy($actor)->whereIn('id', $cardIds)->count()) {
                        $missing[] = 'card';
                    }
                    if ($transaction->category_id && ! Category::query()->ownedBy($actor)->whereKey($transaction->category_id)->exists()) {
                        $missing[] = 'category';
                    }
                    if ($missing !== []) {
                        throw new FinanceRuleViolation('Restore the '.implode(' and ', $missing).' this transaction uses first.');
                    }
                },
                afterChange: fn () => $this->balances->recalculate($accounts, $cards));
        });
    }

    public function forceDelete(User $actor, Transaction $transaction): void
    {
        // A deleted transaction no longer counts, so no balance changes here.
        $this->lifecycle->forceDelete($actor, $transaction, 'transactions', 'this transaction');
    }

    /**
     * Turn the form into stored attributes, checking that every referenced record belongs to the user.
     *
     * @return array<string, mixed>
     */
    private function resolve(User $owner, array $data, ?Transaction $existing): array
    {
        $type = (string) $data['type'];
        $attributes = [
            'type' => $type,
            'status' => (string) $data['status'],
            'occurred_at' => UserTime::toUtc(str_replace('T', ' ', (string) $data['occurred_at']), $this->timezone($owner))->format('Y-m-d H:i:s'),
            'amount' => Money::normalize((string) $data['amount']),
            'source_account_id' => null, 'source_card_id' => null, 'debit_card_id' => null,
            'destination_account_id' => null, 'destination_card_id' => null,
            'category_id' => null,
            'contact_id' => null,
            'payment_method_id' => null,
            'description' => self::blankToNull($data['description'] ?? null),
            'notes' => self::blankToNull($data['notes'] ?? null),
        ];

        if ($type === 'transfer') {
            [$fromKind, $fromId] = $this->holding($owner, (string) ($data['from'] ?? ''), 'from');
            [$toKind, $toId, $toCard] = $this->holding($owner, (string) ($data['to'] ?? ''), 'to');
            if ($fromKind !== 'account') {
                throw new FinanceRuleViolation('Transfers start from an account.', 'from');
            }
            if ($toKind === 'card' && $toCard->card_type === 'debit') {
                throw new FinanceRuleViolation('A debit card spends from its bank account; transfer to that account instead.', 'to');
            }
            if ($toKind === 'account' && $toId === $fromId) {
                throw new FinanceRuleViolation('Choose two different accounts.', 'to');
            }
            $attributes['source_account_id'] = $fromId;
            $attributes[$toKind === 'account' ? 'destination_account_id' : 'destination_card_id'] = $toId;
        } else {
            [$kind, $id, $card] = $this->holding($owner, (string) ($data['holding'] ?? ''), 'holding');
            if ($type === 'income' && $kind !== 'account') {
                throw new FinanceRuleViolation('Income is received into an account.', 'holding');
            }
            if ($kind === 'account') {
                $attributes['source_account_id'] = $id;
            } elseif ($card->card_type === 'debit') {
                $attributes['source_account_id'] = $card->linked_account_id;
                $attributes['debit_card_id'] = $id;
            } else {
                $attributes['source_card_id'] = $id;
            }

            $category = Category::query()->ownedBy($owner)->whereKey((string) ($data['category_id'] ?? ''))->first();
            if ($category === null || $category->kind !== TransactionTypeRules::categoryKind($type)) {
                throw new FinanceRuleViolation('Choose '.($type === 'income' ? 'an income' : 'an expense').' category.', 'category_id');
            }
            if ($category->is_archived && $existing?->category_id !== $category->getKey()) {
                throw new FinanceRuleViolation('This category is archived. Choose another or unarchive it first.', 'category_id');
            }
            $attributes['category_id'] = $category->getKey();
        }

        if (filled($data['contact_id'] ?? null)) {
            $contact = Contact::withTrashed()->ownedBy($owner)->whereKey((string) $data['contact_id'])->first();
            if ($contact === null || ($contact->trashed() && $existing?->contact_id !== $contact->getKey())) {
                throw new FinanceRuleViolation('Choose one of your payees or payers.', 'contact_id');
            }
            $attributes['contact_id'] = $contact->getKey();
        }

        if (filled($data['payment_method_id'] ?? null)) {
            $method = PaymentMethod::query()->whereKey((string) $data['payment_method_id'])->first();
            if ($method === null || (! $method->is_active && $existing?->payment_method_id !== $method->getKey())) {
                throw new FinanceRuleViolation('Choose an available payment method.', 'payment_method_id');
            }
            $attributes['payment_method_id'] = $method->getKey();
        }

        return $attributes;
    }

    /**
     * "account:<id>" or "card:<id>" → [kind, id, card model]. Deleted records are not found.
     *
     * @return array{0: string, 1: string, 2: ?Card}
     */
    private function holding(User $owner, string $value, string $field): array
    {
        [$kind, $id] = array_pad(explode(':', $value, 2), 2, '');
        if ($kind === 'account' && Account::query()->ownedBy($owner)->whereKey($id)->exists()) {
            return ['account', $id, null];
        }
        if ($kind === 'card' && ($card = Card::query()->ownedBy($owner)->whereKey($id)->first())) {
            return ['card', $id, $card];
        }

        throw new FinanceRuleViolation('Choose one of your accounts or cards.', $field);
    }

    /** Status and opening-date checks, done after the rows are locked. */
    private function assertHoldingsUsable(User $owner, array $attributes, ?Transaction $existing): void
    {
        $previous = $existing ? $this->current($existing) : [];
        $occurred = (string) $attributes['occurred_at'];

        foreach (['source_account_id' => 'holding', 'destination_account_id' => 'to'] as $column => $field) {
            if (! $attributes[$column]) {
                continue;
            }
            $field = $attributes['type'] === 'transfer' && $column === 'source_account_id' ? 'from' : $field;
            $account = Account::query()->ownedBy($owner)->whereKey($attributes[$column])->first();
            if ($account === null) {
                throw new FinanceRuleViolation('Choose one of your accounts.', $field);
            }
            if ($account->status === 'closed' && ($previous[$column] ?? null) !== $account->getKey()) {
                throw new FinanceRuleViolation($account->name.' is closed. Reopen it to record new entries.', $field);
            }
            if ($occurred < $this->dayStartUtc($owner, $account->opening_balance_date->format('Y-m-d'))) {
                throw new FinanceRuleViolation('This is before the opening date of '.$account->name.' ('.$account->opening_balance_date->format('d M Y').').', 'occurred_at');
            }
        }

        foreach (['source_card_id' => 'holding', 'debit_card_id' => 'holding', 'destination_card_id' => 'to'] as $column => $field) {
            if (! $attributes[$column]) {
                continue;
            }
            $card = Card::query()->ownedBy($owner)->whereKey($attributes[$column])->first();
            if ($card === null) {
                throw new FinanceRuleViolation('Choose one of your cards.', $field);
            }
            if ($card->status !== 'active' && ($previous[$column] ?? null) !== $card->getKey()) {
                throw new FinanceRuleViolation($card->name.' is '.$card->status.'. Only active cards can be used for new entries.', $field);
            }
            if ($card->opening_outstanding_date && $occurred < $this->dayStartUtc($owner, $card->opening_outstanding_date->format('Y-m-d'))) {
                throw new FinanceRuleViolation('This is before the opening date of '.$card->name.' ('.$card->opening_outstanding_date->format('d M Y').').', 'occurred_at');
            }
        }
    }

    /** @return array{0: list<string|null>, 1: list<string|null>} accounts and cards whose balance an entry touches */
    private function holdings(array $attributes): array
    {
        return [
            [$attributes['source_account_id'] ?? null, $attributes['destination_account_id'] ?? null],
            [$attributes['source_card_id'] ?? null, $attributes['destination_card_id'] ?? null],
        ];
    }

    /** The stored values in the same shape resolve() produces. @return array<string, mixed> */
    private function current(Transaction $transaction): array
    {
        return [
            'type' => $transaction->type->value,
            'status' => $transaction->status->value,
            'occurred_at' => $transaction->occurred_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s'),
            'amount' => (string) $transaction->amount,
            'source_account_id' => $transaction->source_account_id,
            'source_card_id' => $transaction->source_card_id,
            'debit_card_id' => $transaction->debit_card_id,
            'destination_account_id' => $transaction->destination_account_id,
            'destination_card_id' => $transaction->destination_card_id,
            'category_id' => $transaction->category_id,
            'contact_id' => $transaction->contact_id,
            'payment_method_id' => $transaction->payment_method_id,
            'description' => $transaction->description,
            'notes' => $transaction->notes,
        ];
    }
}
