<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\BankInstitution;
use App\Models\Card;
use App\Models\User;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Credit, debit and prepaid cards (CRD) — basic records in Phase 6 (billing cycles and dues come later).
 * Only the last four digits are stored; never the full number, expiry date, CVV or PIN.
 *
 * - Credit card: opening outstanding (what was owed on the opening date) and an optional limit.
 * - Debit card: spends from its linked bank account, so it has no balance of its own.
 * - Prepaid card: holds its own balance; stored as the negative of the available balance (Schema).
 */
final class CardManager
{
    use Masters;

    public const TYPES = ['credit' => 'Credit card', 'debit' => 'Debit card', 'prepaid' => 'Prepaid card'];

    public const NETWORKS = ['visa' => 'Visa', 'mastercard' => 'Mastercard', 'rupay' => 'RuPay', 'amex' => 'American Express', 'diners' => 'Diners Club', 'other' => 'Other'];

    public const STATUSES = ['active' => 'Active', 'blocked' => 'Blocked', 'closed' => 'Closed'];

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly BalanceService $balances,
    ) {}

    public function create(User $owner, array $data): Card
    {
        return DB::transaction(function () use ($owner, $data): Card {
            $type = (string) $data['card_type'];
            $attributes = ['card_type' => $type] + $this->attributes($owner, $type, $data, null) + ['status' => 'active'];
            $card = Card::newForOwner($owner, $attributes);
            $card->reference = $this->references->next($owner, 'CRD');
            $card->current_outstanding = $attributes['opening_outstanding'];
            $card->created_by = $owner->getKey();
            $card->save();
            $this->balances->recalculateCard((string) $card->getKey());
            $this->history->record($owner, 'cards.created', 'cards', self::TYPES[$type].' added', $card);

            return $card->refresh();
        });
    }

    public function update(User $actor, Card $card, array $data): Card
    {
        return DB::transaction(function () use ($actor, $card, $data): Card {
            $this->balances->lock([], [(string) $card->getKey()]);
            $card->refresh();
            $attributes = $this->attributes($actor, (string) $card->card_type, $data, $card);
            $attributes['status'] = array_key_exists((string) ($data['status'] ?? ''), self::STATUSES) ? $data['status'] : $card->status;

            $newDate = $attributes['opening_outstanding_date'];
            if ($newDate !== null && $newDate !== $card->opening_outstanding_date?->format('Y-m-d')) {
                $earlier = DB::table('transactions')->where('user_id', $card->user_id)->whereNull('deleted_at')
                    ->where(fn ($q) => $q->where('source_card_id', $card->getKey())->orWhere('destination_card_id', $card->getKey()))
                    ->where('occurred_at', '<', $this->dayStartUtc($actor, $newDate))->exists();
                if ($earlier) {
                    throw new FinanceRuleViolation('Some transactions of this card happened before that date. Choose a date on or before the first transaction.', 'opening_outstanding_date');
                }
            }

            $fields = array_keys($attributes);
            $before = [];
            foreach ($fields as $field) {
                $value = $card->getAttribute($field);
                $before[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
            }
            $changed = $this->changedFields($before, $attributes);

            $card->fill($attributes);
            $card->updated_by = $actor->getKey();
            $card->save();
            $this->balances->recalculateCard((string) $card->getKey());

            if ($changed !== []) {
                $this->history->record($actor, in_array('status', $changed, true) ? 'cards.status_changed' : 'cards.updated', 'cards',
                    in_array('status', $changed, true) ? 'Card status changed to '.strtolower(self::STATUSES[$attributes['status']]) : 'Card updated', $card, $changed);
            }

            return $card->refresh();
        });
    }

    public function delete(User $actor, Card $card): void
    {
        $this->lifecycle->softDelete($actor, $card, 'cards', 'this card', 'Mark the card closed instead to keep its history.');
    }

    public function restore(User $actor, Card $card): void
    {
        $this->lifecycle->restore($actor, $card, 'cards', 'this card', function () use ($card): void {
            if ($card->linked_account_id && ! Account::query()->ownedBy($card->user_id)->whereKey($card->linked_account_id)->exists()) {
                throw new FinanceRuleViolation('Restore the linked bank account of this card first.');
            }
            if ($card->issuer_bank_institution_id && ! BankInstitution::query()->ownedBy($card->user_id)->whereKey($card->issuer_bank_institution_id)->exists()) {
                throw new FinanceRuleViolation('Restore the bank of this card first.');
            }
        });
    }

    public function forceDelete(User $actor, Card $card): void
    {
        $this->lifecycle->forceDelete($actor, $card, 'cards', 'this card');
    }

    /** @return array<string, mixed> */
    private function attributes(User $owner, string $type, array $data, ?Card $existing): array
    {
        $issuer = null;
        if (filled($data['issuer_bank_institution_id'] ?? null)) {
            $issuer = BankInstitution::query()->ownedBy($owner)->whereKey((string) $data['issuer_bank_institution_id'])->value('id');
            if ($issuer === null) {
                throw new FinanceRuleViolation('Choose one of your banks.', 'issuer_bank_institution_id');
            }
        }

        $linked = null;
        if ($type === 'debit') {
            $linked = Account::query()->ownedBy($owner)->where('account_type', 'bank')->whereKey((string) ($data['linked_account_id'] ?? ''))->value('id');
            if ($linked === null) {
                throw new FinanceRuleViolation('Choose the bank account this debit card spends from.', 'linked_account_id');
            }
            // Past spends were recorded against the linked account; moving the card would rewrite that history.
            if ($existing && $existing->linked_account_id !== $linked
                && DB::table('transactions')->where('user_id', $existing->user_id)->where('debit_card_id', $existing->getKey())->exists()) {
                throw new FinanceRuleViolation('This card already has transactions, so its linked account cannot change. Add a new card instead.', 'linked_account_id');
            }
        }

        $opening = '0.00';
        $openingDate = null;
        if ($type === 'credit') {
            $opening = Money::normalize((string) ($data['opening_outstanding'] ?? '0'));
            $openingDate = (string) $data['opening_outstanding_date'];
        } elseif ($type === 'prepaid') {
            // The form asks for the available balance; the Schema stores its negative as outstanding.
            $available = Money::normalize((string) ($data['opening_available'] ?? '0'));
            $opening = Money::normalize($available === '0.00' ? '0' : (str_starts_with($available, '-') ? ltrim($available, '-') : '-'.$available));
            $openingDate = (string) $data['opening_outstanding_date'];
        }

        return [
            'name' => trim((string) $data['name']),
            'issuer_bank_institution_id' => $issuer,
            'network' => self::blankToNull($data['network'] ?? null),
            'card_last4' => self::blankToNull($data['card_last4'] ?? null),
            'linked_account_id' => $linked,
            'credit_limit' => $type === 'credit' && filled($data['credit_limit'] ?? null) ? Money::normalize((string) $data['credit_limit']) : null,
            'opening_outstanding' => $opening,
            'opening_outstanding_date' => $openingDate,
            'statement_day' => $type === 'credit' && filled($data['statement_day'] ?? null) ? (int) $data['statement_day'] : null,
            'payment_due_day' => $type === 'credit' && filled($data['payment_due_day'] ?? null) ? (int) $data['payment_due_day'] : null,
        ];
    }
}
