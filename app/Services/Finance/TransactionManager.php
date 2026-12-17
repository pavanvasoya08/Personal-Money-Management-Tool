<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Notes\TagSync;
use App\Services\Obligations\ObligationLinks;
use App\Services\Obligations\ObligationSync;
use App\Services\Planning\BudgetAlerts;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use App\Support\UserTime;
use App\View\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Income, expense, transfer and refund transactions (TXN). Every change runs in one database transaction that
 * locks the affected accounts and cards (sorted), writes the transaction (and its split rows) and recalculates
 * their cached balances from the transactions (BalanceService), so a balance can never drift from its
 * transactions. Each change also writes the correction history (MRD Part 9) in the same database transaction.
 *
 * Rules (Schema, transactions and transaction_splits; Financial Calculation Rules):
 * - "Paid from / received in" is an account or card that the user owns and has not deleted. Income goes into an
 *   account. An expense comes from an account, a credit or prepaid card, or a debit card (then the card's
 *   linked account is the source and the card is kept for information). A transfer goes from an account to
 *   another account or to a credit or prepaid card (bill payment, top-up); it is never income or expense.
 * - A closed account or a blocked or closed card cannot be chosen for a new entry; existing entries keep it.
 * - Nothing may happen before the opening date of an account (or card) it uses.
 * - Income and expense need a category of the same kind that is not archived, or a split: at least two rows of
 *   that kind whose amounts add up exactly to the amount (the parent then has no category). Transfers have none.
 * - A refund points to a completed expense of the same user, happens on or after it, and with the other
 *   refunds of that expense cannot exceed its amount. It takes the expense's category; a refund of a split
 *   expense is split in the same proportions (rounding difference on the largest share). It may go to any
 *   account or card the user owns (a debit card refund goes to its linked account).
 * - While an expense has refunds it stays a completed expense, its amount cannot fall below what was refunded
 *   and it cannot move after its first refund; a change of its category or split is passed on to its refunds.
 * - A new entry that looks like an existing one triggers a duplicate warning first (PossibleDuplicate); saving
 *   anyway records duplicate_warning_overridden.
 * - Only completed entries affect balances and totals; pending, failed and cancelled ones are shown, not counted.
 */
final class TransactionManager
{
    use Masters;

    private const MAX_SPLITS = 20;

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly BalanceService $balances,
        private readonly CorrectionHistory $corrections,
        private readonly DuplicateDetector $duplicates,
        private readonly TagSync $tags,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated form data; 'confirm_duplicate' saves despite a duplicate warning
     *
     * @throws PossibleDuplicate when it looks like an existing entry and the user has not confirmed
     */
    public function create(User $owner, array $data): Transaction
    {
        return DB::transaction(function () use ($owner, $data): Transaction {
            [$attributes, $splits] = $this->resolve($owner, $data, null);
            $this->balances->lock(...$this->holdings($attributes));
            $original = $this->lockOriginal($owner, $attributes);
            $this->assertHoldingsUsable($owner, $attributes, null);
            $this->assertRefundFits($owner, $attributes, $original, null);

            $matches = $this->duplicates->matches($owner, $attributes);
            if ($matches !== [] && empty($data['confirm_duplicate'])) {
                throw new PossibleDuplicate($matches);
            }
            $attributes['duplicate_warning_overridden'] = $matches !== [];

            $transaction = Transaction::newForOwner($owner, $attributes);
            $transaction->reference = $this->references->next($owner, 'TXN');
            $transaction->created_by = $owner->getKey();
            $transaction->save();
            $this->writeSplits($owner, $transaction, $splits);
            // MIS-001: custom tags (labels only; they never affect balances or totals).
            if (array_key_exists('tags', $data)) {
                $this->tags->sync($owner, 'transaction', (string) $transaction->getKey(), TagSync::parse($data['tags']));
            }

            $this->balances->recalculate(...$this->holdings($attributes));
            $this->history->record($owner, 'transactions.created', 'transactions', ucfirst($attributes['type']).' recorded', $transaction);
            $this->corrections->created($owner, $transaction, $this->corrections->snapshot($transaction->getKey()));
            $this->checkBudgetsAfterCommit($owner);

            return $transaction->refresh();
        });
    }

    /**
     * Phase 9: a transaction whose attributes the Lending, EMI, Subscription or Recurring module has already
     * worked out (obligation_out and obligation_in, write-offs, expenses funded by an EMI plan, subscription
     * payments). Same locking, checks, reference, balances, history and correction history as create(); the
     * caller writes its obligation link in the same database transaction.
     *
     * @param  array<string, mixed>  $attributes  type, status, occurred_at (UTC), amount and the holding columns
     *
     * @throws PossibleDuplicate unless $confirmDuplicate
     */
    public function record(User $owner, array $attributes, bool $confirmDuplicate = false): Transaction
    {
        $attributes += [
            'status' => 'completed', 'source_account_id' => null, 'source_card_id' => null, 'debit_card_id' => null,
            'destination_account_id' => null, 'destination_card_id' => null, 'category_id' => null, 'is_split' => false,
            'refund_of_transaction_id' => null, 'contact_id' => null, 'payment_method_id' => null, 'description' => null,
            'notes' => null, 'funding_emi_id' => null, 'write_off_loan_id' => null, 'recurring_occurrence_id' => null,
        ];
        $attributes['amount'] = Money::normalize((string) $attributes['amount']);

        return DB::transaction(function () use ($owner, $attributes, $confirmDuplicate): Transaction {
            $this->balances->lock(...$this->holdings($attributes));
            $this->assertHoldingsUsable($owner, $attributes, null);

            $matches = $attributes['write_off_loan_id'] || $attributes['funding_emi_id'] ? [] : $this->duplicates->matches($owner, $attributes);
            if ($matches !== [] && ! $confirmDuplicate) {
                throw new PossibleDuplicate($matches);
            }
            $attributes['duplicate_warning_overridden'] = $matches !== [];

            $transaction = Transaction::newForOwner($owner);
            $transaction->forceFill($attributes);
            $transaction->reference = $this->references->next($owner, 'TXN');
            $transaction->created_by = $owner->getKey();
            $transaction->save();

            $this->balances->recalculate(...$this->holdings($attributes));
            $this->history->record($owner, 'transactions.created', 'transactions', TransactionTypeRules::label($attributes['type']).' recorded', $transaction);
            $this->corrections->created($owner, $transaction, $this->corrections->snapshot($transaction->getKey()));
            $this->checkBudgetsAfterCommit($owner);

            return $transaction->refresh();
        });
    }

    public function update(User $actor, Transaction $transaction, array $data): Transaction
    {
        return DB::transaction(function () use ($actor, $transaction, $data): Transaction {
            [$attributes, $splits] = $this->resolve($actor, $data, $transaction);
            [$oldAccounts, $oldCards] = $this->holdings($this->current($transaction));
            [$newAccounts, $newCards] = $this->holdings($attributes);
            $refundHoldings = $this->refundHoldings($actor, $transaction);
            $this->balances->lock([...$oldAccounts, ...$newAccounts, ...$refundHoldings[0]], [...$oldCards, ...$newCards, ...$refundHoldings[1]]);

            $original = $this->lockOriginal($actor, $attributes);
            $locked = Transaction::query()->ownedBy($actor)->whereKey($transaction->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                throw new FinanceRuleViolation('This transaction no longer exists.');
            }
            if (($owner = ObligationLinks::ownerOf($locked)) !== null) {
                throw new FinanceRuleViolation('This entry belongs to '.$owner.'. Change it there: remove the payment and record it again.');
            }
            $this->assertHoldingsUsable($actor, $attributes, $locked);
            $this->assertRefundFits($actor, $attributes, $original, $locked);
            $this->assertRefundedExpenseKeepsShape($actor, $locked, $attributes);

            $before = $this->corrections->snapshot($locked->getKey());
            $changed = $this->changedFields($this->current($locked), $attributes);
            $locked->fill($attributes);
            $locked->updated_by = $actor->getKey();
            $locked->save();
            $this->writeSplits($actor, $locked, $splits);
            $after = $this->corrections->snapshot($locked->getKey());
            if (array_key_exists('tags', $data)) {
                $id = (string) $locked->getKey();
                $userId = (string) $actor->getKey();
                $oldTags = array_map('mb_strtolower', TagSync::namesFor($userId, 'transaction', [$id])[$id] ?? []);
                $this->tags->sync($actor, 'transaction', $id, TagSync::parse($data['tags']));
                $newTags = array_map('mb_strtolower', TagSync::namesFor($userId, 'transaction', [$id])[$id] ?? []);
                sort($oldTags);
                sort($newTags);
                if ($oldTags !== $newTags) {
                    $changed[] = 'tags';
                }
            }

            $this->balances->recalculate([...$oldAccounts, ...$newAccounts], [...$oldCards, ...$newCards]);
            if (array_intersect(['category', 'splits'], $this->corrections->updated($actor, $locked, $before, $after)) !== []) {
                $this->syncRefunds($actor, $locked);
            }
            if ($changed !== [] || $before !== $after) {
                $this->history->record($actor, 'transactions.updated', 'transactions', 'Transaction edited', $locked, array_values(array_unique([...$changed, ...$this->splitChange($before, $after)])));
            }
            $this->checkBudgetsAfterCommit($actor);

            return $locked->refresh();
        });
    }

    public function delete(User $actor, Transaction $transaction): void
    {
        if (($blocked = ObligationLinks::deletableOnlyWithOwner($transaction)) !== null) {
            throw new FinanceRuleViolation('This entry is part of '.$blocked.'. Delete '.$blocked.' instead; its entries go to the Recycle Bin with it.');
        }
        DB::transaction(function () use ($actor, $transaction): void {
            [$accounts, $cards] = $this->holdings($this->current($transaction));
            $this->balances->lock($accounts, $cards);
            $this->lifecycle->softDelete($actor, $transaction, 'transactions', 'this transaction',
                'Delete or change the records listed first (a refunded expense keeps its refunds; a reconciled entry stays in its reconciliation).',
                afterChange: function () use ($actor, $transaction, $accounts, $cards): void {
                    // Split rows go to the Recycle Bin with their parent, in the same batch.
                    $parent = DB::table('transactions')->where('id', $transaction->getKey())->first(['deleted_at', 'deleted_by', 'deletion_batch_id']);
                    DB::table('transaction_splits')->where('user_id', $transaction->user_id)->where('transaction_id', $transaction->getKey())->whereNull('deleted_at')
                        ->update(['deleted_at' => $parent->deleted_at, 'deleted_by' => $parent->deleted_by, 'deletion_batch_id' => $parent->deletion_batch_id, 'updated_at' => $parent->deleted_at]);
                    // Obligation links (Phase 9) go with it; the loan, installment or charge is worked out again.
                    DB::table('obligation_payments')->where('user_id', $transaction->user_id)->where('transaction_id', $transaction->getKey())->whereNull('deleted_at')
                        ->update(['deleted_at' => $parent->deleted_at, 'deleted_by' => $parent->deleted_by, 'deletion_batch_id' => $parent->deletion_batch_id, 'updated_at' => $parent->deleted_at]);
                    $this->balances->recalculate($accounts, $cards);
                    $this->corrections->event($actor, $transaction, 'deleted');
                    app(ObligationSync::class)->afterTransactionChange($transaction);
                },
                ignoreUses: ['transaction_splits', 'obligation_payments']);
        });
    }

    public function restore(User $actor, Transaction $transaction): void
    {
        DB::transaction(function () use ($actor, $transaction): void {
            [$accounts, $cards] = $this->holdings($this->current($transaction));
            $this->balances->lock($accounts, $cards);
            $batch = null;
            $this->lifecycle->restore($actor, $transaction, 'transactions', 'this transaction',
                beforeRestore: function () use ($actor, $transaction, $accounts, &$batch): void {
                    $batch = DB::table('transactions')->where('id', $transaction->getKey())->value('deletion_batch_id');
                    $missing = [];
                    $accountIds = array_values(array_unique(array_filter($accounts)));
                    if (count($accountIds) > Account::query()->ownedBy($actor)->whereIn('id', $accountIds)->count()) {
                        $missing[] = 'account';
                    }
                    $cardIds = array_values(array_filter([$transaction->source_card_id, $transaction->destination_card_id, $transaction->debit_card_id]));
                    if (count(array_unique($cardIds)) > Card::query()->ownedBy($actor)->whereIn('id', $cardIds)->count()) {
                        $missing[] = 'card';
                    }
                    $categoryIds = array_values(array_unique(array_filter([
                        $transaction->category_id,
                        ...DB::table('transaction_splits')->where('user_id', $actor->getKey())->where('transaction_id', $transaction->getKey())->pluck('category_id')->all(),
                    ])));
                    if (count($categoryIds) > Category::query()->ownedBy($actor)->whereIn('id', $categoryIds)->count()) {
                        $missing[] = 'category';
                    }
                    if ($missing !== []) {
                        throw new FinanceRuleViolation('Restore the '.implode(' and ', $missing).' this transaction uses first.');
                    }
                    app(ObligationSync::class)->assertRestorable($actor, $transaction, $batch);
                    if ($transaction->refund_of_transaction_id) {
                        $original = Transaction::query()->ownedBy($actor)->whereKey($transaction->refund_of_transaction_id)->lockForUpdate()->first();
                        if ($original === null) {
                            throw new FinanceRuleViolation('Restore the expense this refund belongs to first.');
                        }
                        $this->assertRefundFits($actor, $this->current($transaction), $original, $transaction);
                    }
                },
                afterChange: function () use ($actor, $transaction, $accounts, $cards, &$batch): void {
                    DB::table('transaction_splits')->where('user_id', $actor->getKey())->where('transaction_id', $transaction->getKey())
                        ->when($batch, fn ($q, $b) => $q->where('deletion_batch_id', $b))
                        ->update(['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')]);
                    DB::table('obligation_payments')->where('user_id', $actor->getKey())->where('transaction_id', $transaction->getKey())
                        ->when($batch, fn ($q, $b) => $q->where('deletion_batch_id', $b))
                        ->update(['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')]);
                    $this->balances->recalculate($accounts, $cards);
                    $this->corrections->event($actor, $transaction, 'restored');
                    app(ObligationSync::class)->afterTransactionChange($transaction);
                    $this->checkBudgetsAfterCommit($actor);
                });
        });
    }

    public function forceDelete(User $actor, Transaction $transaction): void
    {
        if (($blocked = ObligationLinks::deletableOnlyWithOwner($transaction)) !== null) {
            throw new FinanceRuleViolation('This entry is part of '.$blocked.'. Delete '.$blocked.' permanently instead.');
        }
        // A deleted transaction no longer counts, so no balance changes here. Split rows cascade with it.
        $this->lifecycle->forceDelete($actor, $transaction, 'transactions', 'this transaction',
            ignoreUses: ['transaction_splits', 'obligation_payments'],
            beforeRedact: fn () => $this->corrections->event($actor, $transaction, 'permanently_deleted'));
    }

    /** Budget alerts (Phase 8) look at spending once the change is committed. */
    private function checkBudgetsAfterCommit(User $user): void
    {
        DB::afterCommit(fn () => app(BudgetAlerts::class)->check($user));
    }

    /**
     * Completed and pending refunds already recorded against an expense, and what can still be refunded.
     *
     * @return array{refunded: string, refundable: string}
     */
    public function refundState(Transaction $expense): array
    {
        $refunded = Money::normalize((string) DB::table('transactions')->where('user_id', $expense->user_id)
            ->where('refund_of_transaction_id', $expense->getKey())->whereNull('deleted_at')
            ->whereIn('status', TransactionTypeRules::REFUND_COUNTING_STATUSES)->sum('amount'));

        return ['refunded' => $refunded, 'refundable' => Money::subtract((string) $expense->amount, $refunded)];
    }

    /**
     * Turn the form into stored attributes and split rows, checking that every referenced record belongs to
     * the user.
     *
     * @return array{0: array<string, mixed>, 1: list<array{category_id: string, amount: string, note: ?string}>}
     */
    private function resolve(User $owner, array $data, ?Transaction $existing): array
    {
        $type = (string) $data['type'];
        if ($existing !== null && ($existing->type->value === 'refund') !== ($type === 'refund')) {
            throw new FinanceRuleViolation('A refund stays a refund. Record a new transaction instead.', 'type');
        }
        $attributes = [
            'type' => $type,
            'status' => (string) $data['status'],
            'occurred_at' => UserTime::toUtc(str_replace('T', ' ', (string) $data['occurred_at']), $this->timezone($owner))->format('Y-m-d H:i:s'),
            'amount' => Money::normalize((string) $data['amount']),
            'source_account_id' => null, 'source_card_id' => null, 'debit_card_id' => null,
            'destination_account_id' => null, 'destination_card_id' => null,
            'category_id' => null,
            'is_split' => false,
            'refund_of_transaction_id' => null,
            'contact_id' => null,
            'payment_method_id' => null,
            'description' => self::blankToNull($data['description'] ?? null),
            'notes' => self::blankToNull($data['notes'] ?? null),
        ];
        $splits = [];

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

            if ($type === 'refund') {
                $original = Transaction::query()->ownedBy($owner)->where('reference', (string) ($data['refund_of'] ?? ''))->first();
                if ($original === null || $original->type->value !== 'expense') {
                    throw new FinanceRuleViolation('Choose the expense this refund belongs to.', 'refund_of');
                }
                if ($existing !== null && $existing->refund_of_transaction_id !== $original->getKey()) {
                    throw new FinanceRuleViolation('A refund stays with its expense.', 'refund_of');
                }
                $attributes['refund_of_transaction_id'] = $original->getKey();
                [$attributes['category_id'], $attributes['is_split'], $splits] = $this->refundCategory($owner, $original, $attributes['amount']);
            } elseif (! empty($data['split'])) {
                $splits = $this->resolveSplits($owner, $type, $attributes['amount'], (array) ($data['splits'] ?? []), $existing);
                $attributes['is_split'] = true;
            } else {
                $attributes['category_id'] = $this->resolveCategory($owner, $type, (string) ($data['category_id'] ?? ''), 'category_id', $existing?->category_id)->getKey();
            }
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

        return [$attributes, $splits];
    }

    private function resolveCategory(User $owner, string $type, string $id, string $field, ?string $keepId): Category
    {
        $category = Category::query()->ownedBy($owner)->whereKey($id)->first();
        if ($category === null || $category->kind !== TransactionTypeRules::categoryKind($type)) {
            throw new FinanceRuleViolation('Choose '.($type === 'income' ? 'an income' : 'an expense').' category.', $field);
        }
        if ($category->is_archived && $keepId !== $category->getKey()) {
            throw new FinanceRuleViolation('This category is archived. Choose another or unarchive it first.', $field);
        }

        return $category;
    }

    /**
     * Split rows from the form: blank rows are ignored; at least two rows, each with a category of the right
     * kind and an amount above zero, adding up exactly to the amount.
     *
     * @param  array<int|string, mixed>  $rows
     * @return list<array{category_id: string, amount: string, note: ?string}>
     */
    private function resolveSplits(User $owner, string $type, string $amount, array $rows, ?Transaction $existing): array
    {
        if (! in_array($type, TransactionTypeRules::SPLITTABLE, true)) {
            throw new FinanceRuleViolation('Only income and expenses can be split.', 'splits');
        }
        $kept = $existing ? DB::table('transaction_splits')->where('user_id', $owner->getKey())->where('transaction_id', $existing->getKey())->pluck('category_id')->all() : [];
        $kept[] = $existing?->category_id;

        $splits = [];
        $total = '0.00';
        foreach (array_values($rows) as $i => $row) {
            $row = is_array($row) ? $row : [];
            $category = trim((string) ($row['category_id'] ?? ''));
            $rowAmount = trim((string) ($row['amount'] ?? ''));
            $note = self::blankToNull($row['note'] ?? null);
            if ($category === '' && $rowAmount === '' && $note === null) {
                continue;
            }
            $field = 'splits.'.$i;
            if (! preg_match('/^\d{1,13}(\.\d{1,2})?$/', $rowAmount) || Money::compare($rowAmount, '0') <= 0) {
                throw new FinanceRuleViolation('Each part needs an amount greater than zero, with at most two decimals.', $field.'.amount');
            }
            if ($note !== null && mb_strlen($note) > 255) {
                throw new FinanceRuleViolation('Keep each note under 255 characters.', $field.'.note');
            }
            $resolved = $this->resolveCategory($owner, $type, $category, $field.'.category_id', in_array($category, $kept, true) ? $category : null);
            $splits[] = ['category_id' => $resolved->getKey(), 'amount' => Money::normalize($rowAmount), 'note' => $note];
            $total = Money::add($total, $rowAmount);
        }

        if (count($splits) < 2) {
            throw new FinanceRuleViolation('A split needs at least two parts. To use one category, turn the split off.', 'splits');
        }
        if (count($splits) > self::MAX_SPLITS) {
            throw new FinanceRuleViolation('A split can have at most '.self::MAX_SPLITS.' parts.', 'splits');
        }
        if (Money::compare($total, $amount) !== 0) {
            throw new FinanceRuleViolation('The parts add up to '.Money::format($total).', not '.Money::format($amount).'. Make them equal the amount.', 'splits');
        }

        return $splits;
    }

    /**
     * A refund's category: the expense's category, or for a split expense split rows in the same proportions.
     *
     * @return array{0: ?string, 1: bool, 2: list<array{category_id: string, amount: string, note: ?string}>}
     */
    private function refundCategory(User $owner, Transaction $original, string $amount): array
    {
        if (! $original->is_split) {
            return [$original->category_id, false, []];
        }
        $rows = DB::table('transaction_splits')->where('user_id', $owner->getKey())->where('transaction_id', $original->getKey())
            ->orderBy('created_at')->orderBy('id')->get(['category_id', 'amount']);
        $shares = Money::allocate($amount, $rows->pluck('amount')->map(fn ($a) => (string) $a)->all());
        $splits = [];
        foreach ($rows->values() as $i => $row) {
            if (Money::compare($shares[$i], '0') > 0) {
                $splits[] = ['category_id' => (string) $row->category_id, 'amount' => $shares[$i], 'note' => null];
            }
        }

        // A refund so small that only one share is above zero simply takes that category.
        return count($splits) === 1 ? [$splits[0]['category_id'], false, []] : [null, true, $splits];
    }

    /** @param  list<array{category_id: string, amount: string, note: ?string}>  $splits */
    private function writeSplits(User $owner, Transaction $transaction, array $splits): void
    {
        // Edits replace the rows; the correction history keeps the previous split.
        DB::table('transaction_splits')->where('user_id', $owner->getKey())->where('transaction_id', $transaction->getKey())->delete();
        $now = now('UTC');
        foreach ($splits as $i => $split) {
            DB::table('transaction_splits')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $owner->getKey(), 'transaction_id' => $transaction->getKey(),
                'category_id' => $split['category_id'], 'amount' => $split['amount'], 'note' => $split['note'],
                'created_by' => $owner->getKey(), 'updated_by' => $owner->getKey(),
                // Distinct timestamps keep the entered order.
                'created_at' => $now->copy()->addSeconds($i)->format('Y-m-d H:i:s'), 'updated_at' => $now->format('Y-m-d H:i:s'),
            ]);
        }
    }

    /** A change of an expense's category or split is passed on to its refunds (they always follow the expense). */
    private function syncRefunds(User $actor, Transaction $expense): void
    {
        $refunds = Transaction::withTrashed()->ownedBy($actor)->where('refund_of_transaction_id', $expense->getKey())->lockForUpdate()->get();
        foreach ($refunds as $refund) {
            $before = $this->corrections->snapshot($refund->getKey());
            [$category, $isSplit, $splits] = $this->refundCategory($actor, $expense, (string) $refund->amount);
            DB::table('transactions')->where('id', $refund->getKey())->update(['category_id' => $category, 'is_split' => $isSplit, 'updated_by' => $actor->getKey(), 'updated_at' => now('UTC')]);
            $this->writeSplits($actor, $refund, $splits);
            $this->corrections->updated($actor, $refund, $before, $this->corrections->snapshot($refund->getKey()));
        }
    }

    /** The expense a refund points to, locked so two refunds cannot both pass the limit. */
    private function lockOriginal(User $owner, array $attributes): ?Transaction
    {
        if (empty($attributes['refund_of_transaction_id'])) {
            return null;
        }

        return Transaction::query()->ownedBy($owner)->whereKey($attributes['refund_of_transaction_id'])->lockForUpdate()->first()
            ?? throw new FinanceRuleViolation('The expense this refund belongs to is not available.', 'refund_of');
    }

    private function assertRefundFits(User $owner, array $attributes, ?Transaction $original, ?Transaction $existing): void
    {
        if ($original === null) {
            return;
        }
        if ($original->type->value !== 'expense' || $original->status->value !== 'completed') {
            throw new FinanceRuleViolation('Only a completed expense can be refunded.', 'refund_of');
        }
        if ((string) $attributes['occurred_at'] < $original->occurred_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')) {
            throw new FinanceRuleViolation('A refund cannot happen before the expense ('.Display::dateTime($original->occurred_at).').', 'occurred_at');
        }
        if (! in_array($attributes['status'], TransactionTypeRules::REFUND_COUNTING_STATUSES, true)) {
            return;
        }
        $others = (string) DB::table('transactions')->where('user_id', $owner->getKey())->where('refund_of_transaction_id', $original->getKey())
            ->whereNull('deleted_at')->whereIn('status', TransactionTypeRules::REFUND_COUNTING_STATUSES)
            ->when($existing, fn ($q, $e) => $q->where('id', '<>', $e->getKey()))->sum('amount');
        $available = Money::subtract((string) $original->amount, Money::normalize($others));
        if (Money::compare($attributes['amount'], $available) > 0) {
            throw new FinanceRuleViolation('Refunds on this expense cannot exceed its amount. At most '.Money::format($available).' can still be refunded.', 'amount');
        }
    }

    /** An expense with refunds stays a completed expense, keeps at least the refunded amount and stays before its refunds. */
    private function assertRefundedExpenseKeepsShape(User $owner, Transaction $locked, array $attributes): void
    {
        if ($locked->type->value !== 'expense') {
            return;
        }
        $refunds = DB::table('transactions')->where('user_id', $owner->getKey())->where('refund_of_transaction_id', $locked->getKey())->whereNull('deleted_at');
        if (! (clone $refunds)->exists()) {
            return;
        }
        if ($attributes['type'] !== 'expense' || $attributes['status'] !== 'completed') {
            throw new FinanceRuleViolation('This expense has refunds, so it stays a completed expense. Delete its refunds first to change that.', $attributes['type'] !== 'expense' ? 'type' : 'status');
        }
        $refunded = Money::normalize((string) (clone $refunds)->whereIn('status', TransactionTypeRules::REFUND_COUNTING_STATUSES)->sum('amount'));
        if (Money::compare($attributes['amount'], $refunded) < 0) {
            throw new FinanceRuleViolation('This expense has '.Money::format($refunded).' of refunds; its amount cannot be lower.', 'amount');
        }
        $first = (clone $refunds)->min('occurred_at');
        if ($first !== null && (string) $attributes['occurred_at'] > (string) $first) {
            throw new FinanceRuleViolation('This expense has a refund on '.Display::dateTime((string) $first).'; it cannot happen after that.', 'occurred_at');
        }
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

    /** Accounts and cards of an expense's refunds (locked too when the expense's category passes to them). @return array{0: list<string|null>, 1: list<string|null>} */
    private function refundHoldings(User $owner, Transaction $transaction): array
    {
        $rows = DB::table('transactions')->where('user_id', $owner->getKey())->where('refund_of_transaction_id', $transaction->getKey())->get(['source_account_id', 'source_card_id']);

        return [$rows->pluck('source_account_id')->all(), $rows->pluck('source_card_id')->all()];
    }

    /** @param  array<string, mixed>  $before  @param  array<string, mixed>  $after  @return list<string> */
    private function splitChange(array $before, array $after): array
    {
        return ($before['splits'] ?? null) !== ($after['splits'] ?? null) ? ['splits'] : [];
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
            'is_split' => (bool) $transaction->is_split,
            'refund_of_transaction_id' => $transaction->refund_of_transaction_id,
            'contact_id' => $transaction->contact_id,
            'payment_method_id' => $transaction->payment_method_id,
            'description' => $transaction->description,
            'notes' => $transaction->notes,
        ];
    }
}
