<?php

namespace App\Services\Obligations;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Loan;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\ObligationProgress;
use App\Services\Finance\RecordLifecycle;
use App\Services\Finance\SystemCategories;
use App\Services\Finance\TransactionManager;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Money lent and borrowed (LND / BRW; MRD Part 14 "Money Lending and Borrowing"; Financial Calculation Rules).
 *
 * - Lending: the money leaves an account as obligation_out (link purpose disbursement, principal part = the
 *   principal); repayments come back as obligation_in. Borrowing is the mirror image. Neither is income or
 *   expense; only interest (and fees paid on money borrowed) is.
 * - A repayment is split interest first, then principal, unless the user enters the split. It cannot take the
 *   principal repaid above the principal or the interest above the interest due (when that is known). The one
 *   that clears the loan is recorded with purpose settlement.
 * - A write-off (D-09) closes the loan without a payment: the remaining principal becomes an expense in Loans
 *   Written Off (money lent) or income in Debt Forgiven (money borrowed), moving no account balance.
 * - The loan, its entries and their links go to the Recycle Bin and come back together.
 */
final class LoanManager
{
    public const DIRECTIONS = ['lent' => 'Money I lent', 'borrowed' => 'Money I borrowed'];

    public const INTEREST_TYPES = ['none' => 'No interest', 'simple' => 'Simple interest (% a year)', 'fixed_amount' => 'A fixed amount of interest'];

    public const STATUSES = ['open' => 'Open', 'partially_settled' => 'Partly repaid', 'settled' => 'Settled', 'written_off' => 'Written off'];

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly TransactionManager $transactions,
        private readonly ObligationRecycle $recycle,
        private readonly SystemCategories $systemCategories,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $owner, array $data): Loan
    {
        $direction = (string) ($data['direction'] ?? '');
        if (! array_key_exists($direction, self::DIRECTIONS)) {
            throw new FinanceRuleViolation('Choose whether you lent or borrowed this money.', 'direction');
        }
        $principal = Money::normalize((string) $data['principal']);
        if (Money::compare($principal, '0') <= 0) {
            throw new FinanceRuleViolation('Enter an amount greater than zero.', 'principal');
        }
        $account = $this->account($owner, (string) ($data['account'] ?? ''));
        $occurredAt = Clock::toUtc((string) $data['occurred_at'], (string) $owner->getKey());

        return DB::transaction(function () use ($owner, $data, $direction, $principal, $account, $occurredAt): Loan {
            $loan = Loan::newForOwner($owner, $this->terms($owner, $data, null) + ['direction' => $direction, 'principal' => $principal, 'occurred_at' => $occurredAt, 'status' => 'open']);
            $loan->reference = $this->references->next($owner, $direction === 'lent' ? 'LND' : 'BRW');
            $loan->outstanding_amount = $principal;
            $loan->created_by = $owner->getKey();
            $loan->save();

            $contact = $loan->contact()->first();
            $transaction = $this->transactions->record($owner, [
                'type' => $direction === 'lent' ? 'obligation_out' : 'obligation_in',
                'occurred_at' => $occurredAt, 'amount' => $principal, 'source_account_id' => $account->getKey(),
                'contact_id' => $loan->contact_id,
                'description' => ($direction === 'lent' ? 'Lent to ' : 'Borrowed from ').$contact?->name,
            ], ! empty($data['confirm_duplicate']));
            ObligationLinks::add($transaction, 'disbursement', 'loan_id', $loan->getKey(), $principal, $principal);
            LoanLedger::refresh($loan->getKey());
            $this->history->record($owner, 'loans.created', 'loans', $direction === 'lent' ? 'Money lent recorded' : 'Money borrowed recorded', $loan);

            return $loan->refresh();
        });
    }

    /** Contact, interest terms, due date and notes. The amount and the money that changed hands stay as recorded. @param  array<string, mixed>  $data */
    public function update(User $actor, Loan $loan, array $data): Loan
    {
        return DB::transaction(function () use ($actor, $loan, $data): Loan {
            $locked = $this->lock($actor, $loan);
            $locked->fill($this->terms($actor, $data, $locked));
            $changed = array_keys($locked->getDirty());
            $locked->updated_by = $actor->getKey();
            $locked->save();
            LoanLedger::refresh($locked->getKey());
            if ($changed !== []) {
                $this->history->record($actor, 'loans.updated', 'loans', 'Loan edited', $locked, $changed);
            }

            return $locked->refresh();
        });
    }

    /**
     * A repayment (money coming back on a loan the user gave, or paid back on one the user took).
     *
     * @param  array<string, mixed>  $data  amount, optional principal_part / interest_part / fee_part, occurred_at, account
     */
    public function repay(User $actor, Loan $loan, array $data): void
    {
        DB::transaction(function () use ($actor, $loan, $data): void {
            $locked = $this->lock($actor, $loan);
            $f = LoanLedger::figures($locked);
            if (in_array($f['status'], ['settled', 'written_off'], true)) {
                throw new FinanceRuleViolation('This loan is '.strtolower(self::STATUSES[$f['status']]).'. Nothing is left to repay.');
            }
            $amount = Money::normalize((string) $data['amount']);
            $fee = $locked->direction === 'borrowed' ? Money::normalize((string) (($data['fee_part'] ?? '') ?: '0')) : '0.00';
            if (filled($data['principal_part'] ?? null) || filled($data['interest_part'] ?? null)) {
                $principal = Money::normalize((string) (($data['principal_part'] ?? '') ?: '0'));
                $interest = Money::normalize((string) (($data['interest_part'] ?? '') ?: '0'));
                if (Money::compare(Money::add(Money::add($principal, $interest), $fee), $amount) !== 0) {
                    throw new FinanceRuleViolation('Principal, interest and fees must add up to the amount ('.Money::format($amount).').', 'principal_part');
                }
            } else {
                $split = ObligationProgress::allocate(Money::subtract($amount, $fee), $f['interest_known'] ? $f['interest_left'] : '0.00');
                [$principal, $interest] = [$split['principal'], $split['interest']];
            }
            if (Money::compare($amount, '0') <= 0 || Money::compare($principal, '0') < 0 || Money::compare($interest, '0') < 0 || Money::compare($fee, '0') < 0) {
                throw new FinanceRuleViolation('Enter amounts of zero or more, with an amount greater than zero.', 'amount');
            }
            if (Money::compare($principal, $f['outstanding_principal']) > 0) {
                throw new FinanceRuleViolation('This is more than the principal still owed ('.Money::format($f['outstanding_principal']).'). Record any extra money as a separate transaction.', 'amount');
            }
            if ($locked->interest_type === 'none' && Money::compare($interest, '0') > 0) {
                throw new FinanceRuleViolation('This loan has no interest. Change its interest terms first, or record the extra money as income.', 'interest_part');
            }
            if ($f['interest_known'] && Money::compare($interest, $f['interest_left']) > 0) {
                throw new FinanceRuleViolation('The interest still due is '.Money::format($f['interest_left']).'.', 'interest_part');
            }
            $account = $this->account($actor, (string) ($data['account'] ?? ''));
            $occurredAt = Clock::toUtc((string) $data['occurred_at'], (string) $actor->getKey());
            if ($occurredAt < $locked->occurred_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')) {
                throw new FinanceRuleViolation('A repayment cannot be earlier than the loan itself.', 'occurred_at');
            }
            $clears = Money::compare($principal, $f['outstanding_principal']) === 0 && (! $f['interest_known'] || Money::compare($interest, $f['interest_left']) === 0);

            $transaction = $this->transactions->record($actor, [
                'type' => $locked->direction === 'lent' ? 'obligation_in' : 'obligation_out',
                'occurred_at' => $occurredAt, 'amount' => $amount, 'source_account_id' => $account->getKey(),
                'contact_id' => $locked->contact_id,
                'description' => ($locked->direction === 'lent' ? 'Repayment received' : 'Repayment made').' · '.$locked->reference,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            ], ! empty($data['confirm_duplicate']));
            ObligationLinks::add($transaction, $clears ? 'settlement' : 'repayment', 'loan_id', $locked->getKey(), $amount, $principal, $interest, $fee);
            LoanLedger::refresh($locked->getKey());
            $this->history->record($actor, 'loans.repayment_recorded', 'loans', $clears ? 'Loan settled' : 'Repayment recorded', $locked);
        });
    }

    /** D-09: close the loan without a payment. @param  array<string, mixed>  $data  occurred_at */
    public function writeOff(User $actor, Loan $loan, array $data): void
    {
        DB::transaction(function () use ($actor, $loan, $data): void {
            $locked = $this->lock($actor, $loan);
            $f = LoanLedger::figures($locked);
            if (in_array($f['status'], ['settled', 'written_off'], true) || Money::compare($f['outstanding_principal'], '0') <= 0) {
                throw new FinanceRuleViolation('There is no principal left to write off.');
            }
            $this->systemCategories->ensureFor($actor);
            $key = $locked->direction === 'lent' ? 'loans_written_off' : 'debt_forgiven';
            $category = DB::table('categories')->where('user_id', $actor->getKey())->where('system_key', $key)->value('id');
            $occurredAt = Clock::toUtc((string) $data['occurred_at'], (string) $actor->getKey());
            if ($occurredAt < $locked->occurred_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s')) {
                throw new FinanceRuleViolation('A write-off cannot be earlier than the loan itself.', 'occurred_at');
            }
            $this->transactions->record($actor, [
                'type' => $locked->direction === 'lent' ? 'expense' : 'income',
                'occurred_at' => $occurredAt, 'amount' => $f['outstanding_principal'], 'write_off_loan_id' => $locked->getKey(),
                'category_id' => $category, 'contact_id' => $locked->contact_id,
                'description' => ($locked->direction === 'lent' ? 'Loan written off' : 'Debt forgiven').' · '.$locked->reference,
            ]);
            LoanLedger::refresh($locked->getKey());
            $this->history->record($actor, 'loans.written_off', 'loans', 'Loan written off', $locked);
        });
    }

    public function delete(User $actor, Loan $loan): void
    {
        $this->lifecycle->softDelete($actor, $loan, 'loans', 'this loan', '', afterChange: function () use ($actor, $loan): void {
            $batch = (string) DB::table('loans')->where('id', $loan->getKey())->value('deletion_batch_id');
            $this->recycle->move($actor, $this->entryIds($loan), $batch);
        });
    }

    public function restore(User $actor, Loan $loan): void
    {
        $batch = null;
        $this->lifecycle->restore($actor, $loan, 'loans', 'this loan',
            beforeRestore: function () use ($actor, $loan, &$batch): void {
                $batch = (string) DB::table('loans')->where('id', $loan->getKey())->value('deletion_batch_id');
                if (! Contact::withTrashed()->ownedBy($actor)->whereKey($loan->contact_id)->whereNull('deleted_at')->exists()) {
                    throw new FinanceRuleViolation('Restore the contact this loan is with first.');
                }
            },
            afterChange: function () use ($actor, $loan, &$batch): void {
                $this->recycle->restore($actor, $this->entryIds($loan), (string) $batch);
                LoanLedger::refresh($loan->getKey());
            });
    }

    public function forceDelete(User $actor, Loan $loan): void
    {
        DB::transaction(function () use ($actor, $loan): void {
            if (DB::table('loans')->where('id', $loan->getKey())->value('deleted_at') === null) {
                throw new FinanceRuleViolation('Move this loan to the Recycle Bin before deleting it permanently.');
            }
            $this->recycle->purge($actor, $this->entryIds($loan));
            $this->lifecycle->forceDelete($actor, $loan, 'loans', 'this loan', ignoreUses: ['obligation_payments']);
        });
    }

    /** Every entry of the loan, in or out of the Recycle Bin. @return list<string> */
    public function entryIds(Loan $loan): array
    {
        return array_values(array_unique([
            ...DB::table('obligation_payments')->where('user_id', $loan->user_id)->where('loan_id', $loan->getKey())->pluck('transaction_id')->all(),
            ...DB::table('transactions')->where('user_id', $loan->user_id)->where('write_off_loan_id', $loan->getKey())->pluck('id')->all(),
        ]));
    }

    /** @param  array<string, mixed>  $data @return array<string, mixed> */
    private function terms(User $owner, array $data, ?Loan $existing): array
    {
        $contact = Contact::withTrashed()->ownedBy($owner)->whereKey((string) ($data['contact_id'] ?? ''))->first();
        if ($contact === null || ($contact->trashed() && $existing?->contact_id !== $contact->getKey())) {
            throw new FinanceRuleViolation('Choose the person or organization from your payees and payers.', 'contact_id');
        }
        $type = (string) ($data['interest_type'] ?? 'none');
        if (! array_key_exists($type, self::INTEREST_TYPES)) {
            throw new FinanceRuleViolation('Choose how interest works.', 'interest_type');
        }
        $rate = $type === 'simple' ? trim((string) ($data['interest_rate_annual'] ?? '')) : null;
        if ($type === 'simple' && (! preg_match('/^\d{1,3}(\.\d{1,3})?$/', (string) $rate) || (float) $rate <= 0 || (float) $rate > 100)) {
            throw new FinanceRuleViolation('Enter the yearly interest rate, above 0 and at most 100, with up to three decimals.', 'interest_rate_annual');
        }
        $fixed = $type === 'fixed_amount' ? Money::normalize((string) ($data['interest_fixed_amount'] ?? '0')) : null;
        if ($type === 'fixed_amount' && Money::compare((string) $fixed, '0') <= 0) {
            throw new FinanceRuleViolation('Enter the interest amount agreed.', 'interest_fixed_amount');
        }
        $due = filled($data['due_date'] ?? null) ? (string) $data['due_date'] : null;
        $start = $existing ? Clock::localDate($existing->occurred_at, (string) $owner->getKey()) : substr(str_replace('T', ' ', (string) ($data['occurred_at'] ?? '')), 0, 10);
        if ($due !== null && $due < $start) {
            throw new FinanceRuleViolation('The due date cannot be before the loan date.', 'due_date');
        }

        return [
            'contact_id' => $contact->getKey(), 'interest_type' => $type, 'interest_rate_annual' => $rate,
            'interest_fixed_amount' => $fixed, 'due_date' => $due,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ];
    }

    private function account(User $owner, string $value): Account
    {
        [$kind, $id] = array_pad(explode(':', $value, 2), 2, '');
        $account = $kind === 'account' ? Account::query()->ownedBy($owner)->whereKey($id)->first() : null;

        return $account ?? throw new FinanceRuleViolation('Choose one of your accounts.', 'account');
    }

    private function lock(User $actor, Loan $loan): Loan
    {
        return Loan::query()->ownedBy($actor)->whereKey($loan->getKey())->lockForUpdate()->first()
            ?? throw new FinanceRuleViolation('This loan no longer exists.');
    }
}
