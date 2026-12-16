<?php

namespace App\Services\Obligations;

use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Emi;
use App\Models\EmiInstallment;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\ObligationProgress;
use App\Services\Finance\RecordLifecycle;
use App\Services\Finance\TransactionManager;
use App\Services\Records\LinkedRecords;
use App\Services\References\ReferenceAllocator;
use App\Support\Amortization;
use App\Support\Money;
use App\Support\Recurrence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * EMI plans (EMI; MRD Part 14 "EMI Manager"; Financial Calculation Rules, EMI; Schema, emis, emi_installments).
 *
 * How the principal arrives (disbursement_mode):
 * - to_account: the lender credits one of the user's accounts: obligation_in linked to the plan (disbursement).
 *   No income; the liability rises.
 * - to_seller (D-07): the lender pays a seller. The purchases are completed expenses funded by the plan
 *   (funding_emi_id), adding up exactly to the principal; they move no account balance.
 * - none (card EMI): the purchase is already on the credit card. The plan is a schedule only; its outstanding
 *   principal is never a separate liability.
 *
 * Installments follow the reducing-balance schedule (Amortization), due monthly from the first due date (a
 * month-end date keeps its day). Paying one is obligation_out linked to it; its interest part is an expense
 * (Interest Paid), fees go to Loan Fees, the principal only reduces the liability. A card EMI installment is
 * paid from the card and adds only interest and fees to the card outstanding.
 * A prepayment (principal only) keeps the EMI and shortens the tenure, or keeps the tenure and lowers the EMI;
 * unpaid future installments are worked out again, paid ones never change. Foreclosure pays the outstanding
 * principal plus any charge (a fee part) and waives what is left of the schedule.
 */
final class EmiManager
{
    public const SOURCES = ['bank_loan' => 'Bank or NBFC loan', 'other' => 'Other lender', 'card_emi' => 'Credit card EMI'];

    public const MODES = ['to_account' => 'Paid into my account', 'to_seller' => 'Paid straight to the seller', 'none' => 'Already on my credit card'];

    public const STATUSES = ['draft' => 'Draft', 'active' => 'Active', 'closed' => 'Closed', 'foreclosed' => 'Foreclosed'];

    public const INSTALLMENT_STATUSES = ['upcoming' => 'Upcoming', 'due' => 'Due', 'overdue' => 'Overdue', 'partially_paid' => 'Partly paid', 'paid' => 'Paid', 'waived' => 'Waived'];

    private const MAX_PURCHASES = 20;

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly TransactionManager $transactions,
        private readonly ObligationRecycle $recycle,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $owner, array $data): Emi
    {
        $source = (string) ($data['source'] ?? '');
        if (! array_key_exists($source, self::SOURCES)) {
            throw new FinanceRuleViolation('Choose what kind of EMI this is.', 'source');
        }
        $mode = $source === 'card_emi' ? 'none' : (string) ($data['disbursement_mode'] ?? '');
        if (! in_array($mode, $source === 'card_emi' ? ['none'] : ['to_account', 'to_seller'], true)) {
            throw new FinanceRuleViolation('Choose how the loan amount was paid out.', 'disbursement_mode');
        }
        $principal = Money::normalize((string) $data['principal']);
        $rate = trim((string) ($data['interest_rate_annual'] ?? ''));
        $tenure = (int) ($data['tenure_months'] ?? 0);
        if (Money::compare($principal, '0') <= 0) {
            throw new FinanceRuleViolation('Enter the loan amount.', 'principal');
        }
        if (! preg_match('/^\d{1,3}(\.\d{1,3})?$/', $rate) || (float) $rate > 100) {
            throw new FinanceRuleViolation('Enter the yearly interest rate (0 for a no-cost EMI), at most 100, with up to three decimals.', 'interest_rate_annual');
        }
        if ($tenure < 1 || $tenure > 600) {
            throw new FinanceRuleViolation('Enter the number of months, from 1 to 600.', 'tenure_months');
        }
        $emiAmount = filled($data['emi_amount'] ?? null) ? Money::normalize((string) $data['emi_amount']) : Amortization::emi($principal, $rate, $tenure);
        try {
            $rows = Amortization::schedule($principal, $rate, $emiAmount, 600, $tenure);
        } catch (InvalidArgumentException $e) {
            throw new FinanceRuleViolation($e->getMessage(), 'emi_amount');
        }
        $firstDue = (string) $data['first_due_date'];

        return DB::transaction(function () use ($owner, $data, $source, $mode, $principal, $rate, $emiAmount, $rows, $firstDue): Emi {
            $card = null;
            if ($source === 'card_emi') {
                $card = Card::query()->ownedBy($owner)->whereKey((string) ($data['card_id'] ?? ''))->first();
                if ($card === null || $card->card_type !== 'credit') {
                    throw new FinanceRuleViolation('Choose the credit card the purchase is on.', 'card_id');
                }
            }
            $emi = Emi::newForOwner($owner, $this->details($owner, $data, null) + [
                'source' => $source, 'disbursement_mode' => $mode, 'card_id' => $card?->getKey(), 'principal' => $principal,
                'interest_rate_annual' => $rate, 'tenure_months' => count($rows), 'emi_amount' => $emiAmount, 'first_due_date' => $firstDue, 'status' => 'draft',
            ]);
            $emi->reference = $this->references->next($owner, 'EMI');
            $emi->outstanding_principal = $principal;
            $emi->created_by = $owner->getKey();
            $emi->save();
            $this->writeInstallments($emi, $rows, 1);

            if ($mode === 'to_account') {
                $account = $this->account($owner, (string) ($data['account'] ?? ''), 'account');
                $transaction = $this->transactions->record($owner, [
                    'type' => 'obligation_in', 'occurred_at' => Clock::toUtc((string) $data['occurred_at'], (string) $owner->getKey()),
                    'amount' => $principal, 'source_account_id' => $account->getKey(), 'contact_id' => $emi->lender_contact_id,
                    'description' => 'Loan received · '.$emi->name,
                ], ! empty($data['confirm_duplicate']));
                ObligationLinks::add($transaction, 'disbursement', 'emi_id', $emi->getKey(), $principal, $principal);
            } elseif ($mode === 'to_seller') {
                $this->recordPurchases($owner, $emi, $data);
            }
            EmiLedger::refresh($emi->getKey());
            $this->history->record($owner, 'emi.created', 'emi', 'EMI plan created', $emi);

            return $emi->refresh();
        });
    }

    /** Name, lender and the default paying account; the loan terms stay as set. @param  array<string, mixed>  $data */
    public function update(User $actor, Emi $emi, array $data): Emi
    {
        return DB::transaction(function () use ($actor, $emi, $data): Emi {
            $locked = $this->lock($actor, $emi);
            $locked->fill($this->details($actor, $data, $locked));
            $changed = array_keys($locked->getDirty());
            $locked->updated_by = $actor->getKey();
            $locked->save();
            if ($changed !== []) {
                $this->history->record($actor, 'emi.updated', 'emi', 'EMI plan edited', $locked, $changed);
            }

            return $locked->refresh();
        });
    }

    /**
     * Pay one installment (fully or in part). Parts default to what the installment still needs, interest first.
     *
     * @param  array<string, mixed>  $data  amount, optional principal_part / interest_part, fee_part, occurred_at, holding
     */
    public function payInstallment(User $actor, Emi $emi, EmiInstallment $installment, array $data): void
    {
        DB::transaction(function () use ($actor, $emi, $installment, $data): void {
            $plan = $this->lockActive($actor, $emi);
            $row = EmiInstallment::query()->ownedBy($actor)->where('emi_id', $plan->getKey())->whereKey($installment->getKey())->lockForUpdate()->first()
                ?? throw new FinanceRuleViolation('This installment is not part of this plan.');
            if (in_array($row->status, ['paid', 'waived'], true)) {
                throw new FinanceRuleViolation('This installment is already '.strtolower(self::INSTALLMENT_STATUSES[$row->status]).'.');
            }
            $paid = ObligationLinks::live((string) $actor->getKey())->where('op.emi_installment_id', $row->getKey())->whereIn('op.purpose', ObligationLinks::PAID_PURPOSES)
                ->selectRaw('COALESCE(SUM(op.principal_part),0) p, COALESCE(SUM(op.interest_part),0) i')->first();
            $interestLeft = Money::subtract((string) $row->interest_component, Money::normalize((string) $paid->i));
            $principalLeft = Money::subtract((string) $row->principal_component, Money::normalize((string) $paid->p));
            $remaining = Money::subtract((string) $row->amount_due, Money::add(Money::normalize((string) $paid->p), Money::normalize((string) $paid->i)));

            $amount = Money::normalize((string) $data['amount']);
            $fee = Money::normalize((string) (($data['fee_part'] ?? '') ?: '0'));
            if (filled($data['principal_part'] ?? null) || filled($data['interest_part'] ?? null)) {
                $principal = Money::normalize((string) (($data['principal_part'] ?? '') ?: '0'));
                $interest = Money::normalize((string) (($data['interest_part'] ?? '') ?: '0'));
                if (Money::compare(Money::add(Money::add($principal, $interest), $fee), $amount) !== 0) {
                    throw new FinanceRuleViolation('Principal, interest and fees must add up to the amount ('.Money::format($amount).').', 'principal_part');
                }
            } else {
                $split = ObligationProgress::allocate(Money::subtract($amount, $fee), Money::compare($interestLeft, '0') > 0 ? $interestLeft : '0.00');
                [$principal, $interest] = [$split['principal'], $split['interest']];
            }
            if (Money::compare($amount, '0') <= 0 || Money::compare($principal, '0') < 0 || Money::compare($interest, '0') < 0 || Money::compare($fee, '0') < 0) {
                throw new FinanceRuleViolation('Enter an amount greater than zero; parts cannot be negative.', 'amount');
            }
            if (Money::compare(Money::add($principal, $interest), $remaining) > 0) {
                throw new FinanceRuleViolation('This is more than the installment still needs ('.Money::format($remaining).'). Record any extra money as a prepayment.', 'amount');
            }
            if (Money::compare($principal, $principalLeft) > 0 && Money::compare($principalLeft, '0') >= 0) {
                throw new FinanceRuleViolation('The principal still due on this installment is '.Money::format($principalLeft).'.', 'principal_part');
            }

            $transaction = $this->transactions->record($actor, $this->payment($actor, $plan, $data, $amount, 'Installment '.$row->installment_no.' · '.$plan->name), ! empty($data['confirm_duplicate']));
            ObligationLinks::add($transaction, 'repayment', 'emi_installment_id', $row->getKey(), $amount, $principal, $interest, $fee);
            EmiLedger::refresh($plan->getKey());
            $this->history->record($actor, 'emi.installment_paid', 'emi', 'Installment '.$row->installment_no.' payment recorded', $plan);
        });
    }

    /**
     * Pay extra principal. 'keep' = 'emi' keeps the installment and shortens the tenure; 'tenure' keeps the number
     * of installments and lowers the EMI. Unpaid installments are worked out again.
     *
     * @param  array<string, mixed>  $data  amount, keep, occurred_at, holding
     */
    public function prepay(User $actor, Emi $emi, array $data): void
    {
        DB::transaction(function () use ($actor, $emi, $data): void {
            $plan = $this->lockActive($actor, $emi);
            $amount = Money::normalize((string) $data['amount']);
            $keep = (string) ($data['keep'] ?? '');
            if (! in_array($keep, ['emi', 'tenure'], true)) {
                throw new FinanceRuleViolation('Choose whether to keep the EMI or the number of installments.', 'keep');
            }
            if (Money::compare($amount, '0') <= 0 || Money::compare($amount, (string) $plan->outstanding_principal) >= 0) {
                throw new FinanceRuleViolation('Enter an amount above zero and below the outstanding principal ('.Money::format((string) $plan->outstanding_principal).'). To pay it all, foreclose the plan.', 'amount');
            }
            if (DB::table('emi_installments')->where('emi_id', $plan->getKey())->whereNull('deleted_at')->where('status', 'partially_paid')->exists()) {
                throw new FinanceRuleViolation('Finish paying the partly paid installment first.', 'amount');
            }
            $transaction = $this->transactions->record($actor, $this->payment($actor, $plan, $data, $amount, 'Prepayment · '.$plan->name), ! empty($data['confirm_duplicate']));
            ObligationLinks::add($transaction, 'prepayment', 'emi_id', $plan->getKey(), $amount, $amount);
            EmiLedger::refresh($plan->getKey());
            $this->reschedule($plan->refresh(), $keep);
            EmiLedger::refresh($plan->getKey());
            $this->history->record($actor, 'emi.prepaid', 'emi', $keep === 'emi' ? 'Prepayment recorded; tenure shortened' : 'Prepayment recorded; EMI lowered', $plan, ['schedule']);
        });
    }

    /** Pay off the outstanding principal plus any foreclosure charge. @param  array<string, mixed>  $data  fee_part, occurred_at, holding */
    public function foreclose(User $actor, Emi $emi, array $data): void
    {
        DB::transaction(function () use ($actor, $emi, $data): void {
            $plan = $this->lockActive($actor, $emi);
            $principal = Money::normalize((string) $plan->outstanding_principal);
            $fee = Money::normalize((string) (($data['fee_part'] ?? '') ?: '0'));
            if (Money::compare($fee, '0') < 0) {
                throw new FinanceRuleViolation('The charge cannot be negative.', 'fee_part');
            }
            $amount = Money::add($principal, $fee);
            $transaction = $this->transactions->record($actor, $this->payment($actor, $plan, $data, $amount, 'Foreclosure · '.$plan->name), ! empty($data['confirm_duplicate']));
            ObligationLinks::add($transaction, 'settlement', 'emi_id', $plan->getKey(), $amount, $principal, '0.00', $fee);
            EmiLedger::refresh($plan->getKey());
            $this->history->record($actor, 'emi.foreclosed', 'emi', 'EMI plan foreclosed', $plan);
        });
    }

    public function delete(User $actor, Emi $emi): void
    {
        $this->lifecycle->softDelete($actor, $emi, 'emi', 'this EMI plan', '', afterChange: function () use ($actor, $emi): void {
            $row = DB::table('emis')->where('id', $emi->getKey())->first(['deleted_at', 'deleted_by', 'deletion_batch_id']);
            $this->recycle->move($actor, $this->entryIds($emi), (string) $row->deletion_batch_id);
            DB::table('emi_installments')->where('emi_id', $emi->getKey())->whereNull('deleted_at')
                ->update(['deleted_at' => $row->deleted_at, 'deleted_by' => $row->deleted_by, 'deletion_batch_id' => $row->deletion_batch_id, 'updated_at' => $row->deleted_at]);
        }, ignoreUses: ['transactions', 'obligation_payments']);
    }

    public function restore(User $actor, Emi $emi): void
    {
        $batch = null;
        $this->lifecycle->restore($actor, $emi, 'emi', 'this EMI plan',
            beforeRestore: function () use ($emi, &$batch): void {
                $batch = (string) DB::table('emis')->where('id', $emi->getKey())->value('deletion_batch_id');
                foreach (['card_id' => 'cards', 'payment_account_id' => 'accounts', 'lender_contact_id' => 'contacts'] as $column => $table) {
                    if ($emi->{$column} && DB::table($table)->where('id', $emi->{$column})->whereNotNull('deleted_at')->exists()) {
                        throw new FinanceRuleViolation('Restore the '.rtrim($table, 's').' this plan uses first.');
                    }
                }
            },
            afterChange: function () use ($actor, $emi, &$batch): void {
                DB::table('emi_installments')->where('emi_id', $emi->getKey())->where('deletion_batch_id', $batch)
                    ->update(['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')]);
                $this->recycle->restore($actor, $this->entryIds($emi), (string) $batch);
                EmiLedger::refresh($emi->getKey());
            });
    }

    public function forceDelete(User $actor, Emi $emi): void
    {
        DB::transaction(function () use ($actor, $emi): void {
            if (DB::table('emis')->where('id', $emi->getKey())->value('deleted_at') === null) {
                throw new FinanceRuleViolation('Move this EMI plan to the Recycle Bin before deleting it permanently.');
            }
            $this->recycle->purge($actor, $this->entryIds($emi));
            $this->lifecycle->forceDelete($actor, $emi, 'emi', 'this EMI plan', ignoreUses: ['obligation_payments', 'emi_installments']);
        });
    }

    /** Every entry of the plan: disbursement, funded purchases, installment payments, prepayments, foreclosure. @return list<string> */
    public function entryIds(Emi $emi): array
    {
        $installments = DB::table('emi_installments')->where('emi_id', $emi->getKey())->pluck('id')->all();

        return array_values(array_unique([
            ...DB::table('obligation_payments')->where('user_id', $emi->user_id)->where(fn ($q) => $q->where('emi_id', $emi->getKey())->orWhereIn('emi_installment_id', $installments))->pluck('transaction_id')->all(),
            ...DB::table('transactions')->where('user_id', $emi->user_id)->where('funding_emi_id', $emi->getKey())->pluck('id')->all(),
        ]));
    }

    /** Replace the unpaid installments after a prepayment. */
    private function reschedule(Emi $plan, string $keep): void
    {
        $unpaid = DB::table('emi_installments')->where('emi_id', $plan->getKey())->whereNull('deleted_at')
            ->whereNotIn('status', ['paid', 'waived'])->where('amount_paid', 0)->orderBy('installment_no')->get(['id', 'installment_no']);
        if ($unpaid->isEmpty()) {
            return;
        }
        $outstanding = (string) $plan->outstanding_principal;
        $rate = (string) $plan->interest_rate_annual;
        if ($keep === 'tenure') {
            $schedule = Amortization::forTenure($outstanding, $rate, $unpaid->count());
            $rows = $schedule['rows'];
            $plan->emi_amount = $schedule['emi'];
        } else {
            $rows = Amortization::schedule($outstanding, $rate, (string) $plan->emi_amount);
        }
        // Reminders of the replaced installments go too; the engine makes new ones for the new schedule.
        app(LinkedRecords::class)->forgetSources((string) $plan->user_id, 'emi_installment_id', $unpaid->pluck('id')->all());
        DB::table('emi_installments')->whereIn('id', $unpaid->pluck('id')->all())->delete();
        $this->writeInstallments($plan, $rows, (int) $unpaid->first()->installment_no);
        $plan->tenure_months = (int) DB::table('emi_installments')->where('emi_id', $plan->getKey())->whereNull('deleted_at')->count();
        $plan->save();
    }

    /** @param  list<array{principal: string, interest: string, amount: string}>  $rows */
    private function writeInstallments(Emi $emi, array $rows, int $firstNo): void
    {
        $now = now('UTC');
        $anchor = $emi->first_due_date instanceof \DateTimeInterface ? $emi->first_due_date->format('Y-m-d') : (string) $emi->first_due_date;
        foreach ($rows as $i => $row) {
            $no = $firstNo + $i;
            DB::table('emi_installments')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $emi->user_id, 'emi_id' => $emi->getKey(), 'installment_no' => $no,
                'due_date' => Recurrence::nth($anchor, 'monthly', 1, $no - 1),
                'principal_component' => $row['principal'], 'interest_component' => $row['interest'], 'amount_due' => $row['amount'],
                'amount_paid' => '0.00', 'status' => 'upcoming', 'created_by' => $emi->user_id, 'updated_by' => $emi->user_id,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /** D-07 purchases paid by the lender: completed expenses funded by the plan, adding up to the principal. @param  array<string, mixed>  $data */
    private function recordPurchases(User $owner, Emi $emi, array $data): void
    {
        $occurredAt = Clock::toUtc((string) $data['occurred_at'], (string) $owner->getKey());
        $total = '0.00';
        $count = 0;
        foreach (array_values((array) ($data['purchases'] ?? [])) as $i => $row) {
            $row = is_array($row) ? $row : [];
            $categoryId = trim((string) ($row['category_id'] ?? ''));
            $amount = trim((string) ($row['amount'] ?? ''));
            if ($categoryId === '' && $amount === '') {
                continue;
            }
            if (! preg_match('/^\d{1,13}(\.\d{1,2})?$/', $amount) || Money::compare($amount, '0') <= 0) {
                throw new FinanceRuleViolation('Each purchase needs an amount greater than zero.', 'purchases.'.$i.'.amount');
            }
            $category = Category::query()->ownedBy($owner)->whereKey($categoryId)->where('kind', 'expense')->where('is_archived', false)->first();
            if ($category === null) {
                throw new FinanceRuleViolation('Choose an expense category.', 'purchases.'.$i.'.category_id');
            }
            if (++$count > self::MAX_PURCHASES) {
                throw new FinanceRuleViolation('Add at most '.self::MAX_PURCHASES.' purchases.', 'purchases');
            }
            $description = trim((string) ($row['description'] ?? '')) ?: 'Paid by lender · '.$emi->name;
            $this->transactions->record($owner, [
                'type' => 'expense', 'occurred_at' => $occurredAt, 'amount' => Money::normalize($amount), 'funding_emi_id' => $emi->getKey(),
                'category_id' => $category->getKey(), 'contact_id' => $emi->lender_contact_id, 'description' => mb_substr($description, 0, 255),
            ]);
            $total = Money::add($total, $amount);
        }
        if (Money::compare($total, (string) $emi->principal) !== 0) {
            throw new FinanceRuleViolation('The purchases add up to '.Money::format($total).'; they must equal the loan amount ('.Money::format((string) $emi->principal).').', 'purchases');
        }
    }

    /** The transaction attributes of a payment: from the plan's card for a card EMI, otherwise from an account. @param  array<string, mixed>  $data @return array<string, mixed> */
    private function payment(User $actor, Emi $plan, array $data, string $amount, string $description): array
    {
        $attributes = [
            'type' => 'obligation_out', 'occurred_at' => Clock::toUtc((string) $data['occurred_at'], (string) $actor->getKey()), 'amount' => $amount,
            'contact_id' => $plan->lender_contact_id, 'description' => mb_substr($description, 0, 255),
        ];
        if ($plan->source === 'card_emi') {
            $attributes['source_card_id'] = $plan->card_id;
        } else {
            $attributes['source_account_id'] = $this->account($actor, (string) ($data['holding'] ?? ''), 'holding')->getKey();
        }

        return $attributes;
    }

    /** @param  array<string, mixed>  $data @return array<string, mixed> */
    private function details(User $owner, array $data, ?Emi $existing): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            throw new FinanceRuleViolation('Enter a name of up to 150 characters, for example "Home loan — SBI".', 'name');
        }
        $lender = null;
        if (filled($data['lender_contact_id'] ?? null)) {
            $lender = Contact::withTrashed()->ownedBy($owner)->whereKey((string) $data['lender_contact_id'])->first();
            if ($lender === null || ($lender->trashed() && $existing?->lender_contact_id !== $lender->getKey())) {
                throw new FinanceRuleViolation('Choose the lender from your payees and payers.', 'lender_contact_id');
            }
        }
        $account = filled($data['payment_account_id'] ?? null) ? $this->account($owner, 'account:'.$data['payment_account_id'], 'payment_account_id') : null;

        return ['name' => $name, 'lender_contact_id' => $lender?->getKey(), 'payment_account_id' => $account?->getKey()];
    }

    private function account(User $owner, string $value, string $field): Account
    {
        [$kind, $id] = array_pad(explode(':', $value, 2), 2, '');
        $account = $kind === 'account' ? Account::query()->ownedBy($owner)->whereKey($id)->first() : null;

        return $account ?? throw new FinanceRuleViolation('Choose one of your accounts.', $field);
    }

    private function lock(User $actor, Emi $emi): Emi
    {
        return Emi::query()->ownedBy($actor)->whereKey($emi->getKey())->lockForUpdate()->first()
            ?? throw new FinanceRuleViolation('This EMI plan no longer exists.');
    }

    private function lockActive(User $actor, Emi $emi): Emi
    {
        $plan = $this->lock($actor, $emi);
        if ($plan->status !== 'active') {
            throw new FinanceRuleViolation('This plan is '.strtolower(self::STATUSES[$plan->status] ?? $plan->status).'; payments can be recorded only on an active plan.');
        }

        return $plan;
    }
}
