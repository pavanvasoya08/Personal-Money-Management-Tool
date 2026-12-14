<?php

namespace App\Services\Obligations;

use App\Models\Loan;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\FinanceRuleViolation;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Keeps loans, EMI plans and subscription charges in step when one of their payment transactions is deleted or
 * restored from the Transactions screens (Financial Calculation Rules: "Deleting a payment transaction
 * recalculates total paid, remaining and status at once; restoring it does the same").
 */
final class ObligationSync
{
    public function afterTransactionChange(Transaction $transaction): void
    {
        $userId = (string) $transaction->user_id;
        $links = DB::table('obligation_payments')->where('user_id', $userId)->where('transaction_id', $transaction->getKey())
            ->get(['loan_id', 'emi_id', 'emi_installment_id', 'subscription_charge_id']);

        $loans = array_filter([$transaction->write_off_loan_id, ...$links->pluck('loan_id')->all()]);
        $emis = array_filter([
            ...$links->pluck('emi_id')->all(),
            ...DB::table('emi_installments')->whereIn('id', $links->pluck('emi_installment_id')->filter()->all())->pluck('emi_id')->all(),
        ]);
        foreach (array_unique($loans) as $id) {
            LoanLedger::refresh((string) $id);
        }
        foreach (array_unique($emis) as $id) {
            EmiLedger::refresh((string) $id);
        }
        foreach ($links->pluck('subscription_charge_id')->filter()->unique() as $id) {
            SubscriptionLedger::refreshCharge((string) $id);
        }
    }

    /** A payment comes back only while what it paid is still there and it does not pay more than is owed. */
    public function assertRestorable(User $actor, Transaction $transaction, ?string $batch): void
    {
        $userId = (string) $actor->getKey();
        if ($transaction->write_off_loan_id && DB::table('loans')->where('id', $transaction->write_off_loan_id)->whereNotNull('deleted_at')->exists()) {
            throw new FinanceRuleViolation('Restore the loan this write-off belongs to first.');
        }
        $links = DB::table('obligation_payments')->where('user_id', $userId)->where('transaction_id', $transaction->getKey())
            ->when($batch, fn ($q, $b) => $q->where('deletion_batch_id', $b))->get();
        foreach ($links as $link) {
            foreach (['loan_id' => 'loans', 'emi_id' => 'emis', 'emi_installment_id' => 'emi_installments', 'subscription_charge_id' => 'subscription_charges'] as $column => $table) {
                if ($link->{$column} && DB::table($table)->where('id', $link->{$column})->whereNotNull('deleted_at')->exists()) {
                    throw new FinanceRuleViolation('Restore what this payment belongs to first.');
                }
            }
            if (! in_array($link->purpose, ObligationLinks::PAID_PURPOSES, true)) {
                continue;
            }
            if ($link->subscription_charge_id) {
                $charge = DB::table('subscription_charges')->where('id', $link->subscription_charge_id)->first(['amount_due']);
                $paid = ObligationLinks::paid($userId, 'subscription_charge_id', (string) $link->subscription_charge_id)['applied'];
                $this->assertFits(Money::add($paid, (string) $link->amount_applied), (string) $charge->amount_due);
            }
            if ($link->emi_installment_id) {
                $row = DB::table('emi_installments')->where('id', $link->emi_installment_id)->first(['amount_due', 'amount_paid']);
                $this->assertFits(Money::add((string) $row->amount_paid, Money::add((string) $link->principal_part, (string) $link->interest_part)), (string) $row->amount_due);
            }
            if ($link->loan_id) {
                $loan = Loan::withTrashed()->find($link->loan_id);
                if ($loan && $loan->status === 'written_off') {
                    throw new FinanceRuleViolation('This loan has been written off. Delete the write-off first.');
                }
                $f = LoanLedger::figures($loan);
                $this->assertFits((string) $link->principal_part, $f['outstanding_principal']);
            }
        }
    }

    private function assertFits(string $amount, string $limit): void
    {
        if (Money::compare($amount, $limit) > 0) {
            throw new FinanceRuleViolation('Restoring this payment would pay more than is owed. Remove a later payment first.');
        }
    }
}
