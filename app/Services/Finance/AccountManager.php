<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\BankInstitution;
use App\Models\User;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Bank and cash accounts (ACC). Full account numbers, banking passwords and credentials are never stored:
 * only the last four digits, for recognition. The current balance is a cache kept by the BalanceService.
 */
final class AccountManager
{
    use Masters;

    public const TYPES = ['bank' => 'Bank account', 'cash' => 'Cash'];

    public const SUBTYPES = ['savings' => 'Savings', 'current' => 'Current', 'salary' => 'Salary', 'other' => 'Other'];

    public const STATUSES = ['active' => 'Active', 'closed' => 'Closed'];

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly BalanceService $balances,
    ) {}

    /** @param  array<string, mixed>  $data  validated form data */
    public function create(User $owner, array $data): Account
    {
        return DB::transaction(function () use ($owner, $data): Account {
            $type = (string) $data['account_type'];
            $attributes = ['account_type' => $type] + $this->attributes($owner, $type, $data) + ['status' => 'active'];
            $account = Account::newForOwner($owner, $attributes);
            $account->reference = $this->references->next($owner, 'ACC');
            $account->current_balance = $attributes['opening_balance'];
            $account->created_by = $owner->getKey();
            $account->save();
            $this->balances->recalculateAccount((string) $account->getKey());
            $this->history->record($owner, 'accounts.created', 'accounts', $type === 'cash' ? 'Cash account added' : 'Bank account added', $account);

            return $account->refresh();
        });
    }

    public function update(User $actor, Account $account, array $data): Account
    {
        return DB::transaction(function () use ($actor, $account, $data): Account {
            $this->balances->lock([(string) $account->getKey()], []);
            $account->refresh();
            $attributes = $this->attributes($actor, (string) $account->account_type, $data);
            $attributes['status'] = array_key_exists((string) ($data['status'] ?? ''), self::STATUSES) ? $data['status'] : $account->status;

            $newDate = (string) $attributes['opening_balance_date'];
            if ($newDate !== $account->opening_balance_date->format('Y-m-d')) {
                $earlier = DB::table('transactions')->where('user_id', $account->user_id)->whereNull('deleted_at')
                    ->where(fn ($q) => $q->where('source_account_id', $account->getKey())->orWhere('destination_account_id', $account->getKey()))
                    ->where('occurred_at', '<', $this->dayStartUtc($actor, $newDate))->exists();
                if ($earlier) {
                    throw new FinanceRuleViolation('Some transactions of this account happened before that date. Choose a date on or before the first transaction.', 'opening_balance_date');
                }
            }

            $before = [
                'name' => $account->name, 'bank_institution_id' => $account->bank_institution_id, 'bank_account_subtype' => $account->bank_account_subtype,
                'account_number_last4' => $account->account_number_last4, 'opening_balance' => $account->opening_balance,
                'opening_balance_date' => $account->opening_balance_date->format('Y-m-d'), 'status' => $account->status,
                'include_in_net_worth' => $account->include_in_net_worth ? '1' : '0', 'notes' => $account->notes,
            ];
            $after = $attributes;
            $after['include_in_net_worth'] = $attributes['include_in_net_worth'] ? '1' : '0';
            $changed = $this->changedFields($before, $after);

            $account->fill($attributes);
            $account->updated_by = $actor->getKey();
            $account->save();
            $this->balances->recalculateAccount((string) $account->getKey());

            if ($changed !== []) {
                $event = match (true) {
                    in_array('status', $changed, true) && $attributes['status'] === 'closed' => 'accounts.closed',
                    in_array('status', $changed, true) => 'accounts.reopened',
                    default => 'accounts.updated',
                };
                $this->history->record($actor, $event, 'accounts', match ($event) {
                    'accounts.closed' => 'Account closed', 'accounts.reopened' => 'Account reopened', default => 'Account updated',
                }, $account, $changed);
            }

            return $account->refresh();
        });
    }

    public function delete(User $actor, Account $account): void
    {
        $this->lifecycle->softDelete($actor, $account, 'accounts', 'this account', 'Close the account instead to keep its history.');
    }

    public function restore(User $actor, Account $account): void
    {
        $this->lifecycle->restore($actor, $account, 'accounts', 'this account', function () use ($account): void {
            if ($account->bank_institution_id && ! BankInstitution::query()->ownedBy($account->user_id)->whereKey($account->bank_institution_id)->exists()) {
                throw new FinanceRuleViolation('Restore the bank of this account first.');
            }
        });
    }

    public function forceDelete(User $actor, Account $account): void
    {
        $this->lifecycle->forceDelete($actor, $account, 'accounts', 'this account');
    }

    /** @return array<string, mixed> */
    private function attributes(User $owner, string $type, array $data): array
    {
        $institution = null;
        if ($type === 'bank') {
            $institution = BankInstitution::query()->ownedBy($owner)->whereKey((string) ($data['bank_institution_id'] ?? ''))->value('id');
            if ($institution === null) {
                throw new FinanceRuleViolation('Choose one of your banks.', 'bank_institution_id');
            }
        }

        return [
            'name' => trim((string) $data['name']),
            'bank_institution_id' => $institution,
            'bank_account_subtype' => $type === 'bank' ? ($data['bank_account_subtype'] ?? 'savings') : null,
            'account_number_last4' => $type === 'bank' ? self::blankToNull($data['account_number_last4'] ?? null) : null,
            'opening_balance' => Money::normalize((string) ($data['opening_balance'] ?? '0')),
            'opening_balance_date' => (string) $data['opening_balance_date'],
            'include_in_net_worth' => (bool) ($data['include_in_net_worth'] ?? false),
            'notes' => self::blankToNull($data['notes'] ?? null),
        ];
    }
}
