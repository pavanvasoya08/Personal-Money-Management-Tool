<?php

namespace App\Services\Obligations;

use App\Models\Transaction;
use App\Services\Finance\BalanceService;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * obligation_payments: the link between a transaction and the loan, EMI plan, installment or subscription charge
 * it creates or pays (Schema, obligation_payments; Financial Calculation Rules, partial payments).
 *
 * - principal_part + interest_part + fee_part = amount_applied (database CHECK)
 * - only repayment, prepayment, settlement and charge_payment count as paid; a disbursement sets what is owed
 * - a link counts while it and its transaction are not deleted and the transaction is completed
 */
final class ObligationLinks
{
    public const PAID_PURPOSES = ['repayment', 'prepayment', 'settlement', 'charge_payment'];

    public static function add(Transaction $transaction, string $purpose, string $column, string $targetId, string $amount, string $principal = '0.00', string $interest = '0.00', string $fee = '0.00'): void
    {
        $now = now('UTC');
        DB::table('obligation_payments')->insert([
            'id' => (string) Str::ulid(), 'user_id' => $transaction->user_id, 'transaction_id' => $transaction->getKey(), 'purpose' => $purpose,
            'loan_id' => null, 'emi_id' => null, 'emi_installment_id' => null, 'subscription_charge_id' => null, $column => $targetId,
            'amount_applied' => Money::normalize($amount), 'principal_part' => Money::normalize($principal),
            'interest_part' => Money::normalize($interest), 'fee_part' => Money::normalize($fee),
            'created_by' => $transaction->user_id, 'updated_by' => $transaction->user_id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        // A card EMI link changes what the entry adds to the card (interest and fees only), so the balances of
        // its account or card are worked out again now that the link exists.
        app(BalanceService::class)->recalculate(
            array_filter([$transaction->source_account_id, $transaction->destination_account_id]),
            array_filter([$transaction->source_card_id, $transaction->destination_card_id]),
        );
    }

    /** Links that count: not deleted, on a completed transaction that is not deleted. */
    public static function live(string $userId): Builder
    {
        return DB::table('obligation_payments as op')
            ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'op.transaction_id')->on('t.user_id', '=', 'op.user_id'))
            ->where('op.user_id', $userId)->whereNull('op.deleted_at')->whereNull('t.deleted_at')->where('t.status', 'completed');
    }

    /**
     * Paid sums for one obligation column and id.
     *
     * @return array{applied: string, principal: string, interest: string, fee: string}
     */
    public static function paid(string $userId, string $column, string $id, array $purposes = self::PAID_PURPOSES): array
    {
        $row = self::live($userId)->where('op.'.$column, $id)->whereIn('op.purpose', $purposes)->selectRaw(
            'COALESCE(SUM(op.amount_applied),0) a, COALESCE(SUM(op.principal_part),0) p, COALESCE(SUM(op.interest_part),0) i, COALESCE(SUM(op.fee_part),0) f'
        )->first();

        return ['applied' => Money::normalize((string) $row->a), 'principal' => Money::normalize((string) $row->p), 'interest' => Money::normalize((string) $row->i), 'fee' => Money::normalize((string) $row->f)];
    }

    /** What a transaction belongs to, for messages ("loan LND-000001"), or null for an ordinary entry. */
    public static function ownerOf(Transaction $transaction): ?string
    {
        $userId = (string) $transaction->user_id;
        if ($transaction->write_off_loan_id) {
            return 'loan '.DB::table('loans')->where('id', $transaction->write_off_loan_id)->value('reference');
        }
        if ($transaction->funding_emi_id) {
            return 'EMI plan '.DB::table('emis')->where('id', $transaction->funding_emi_id)->value('reference');
        }
        $link = DB::table('obligation_payments')->where('user_id', $userId)->where('transaction_id', $transaction->getKey())
            ->orderByRaw('deleted_at IS NULL DESC')->first();
        if ($link !== null && $link->deleted_at !== null && $transaction->deleted_at === null) {
            $link = null; // its subscription is in the Recycle Bin; the payment stays an ordinary expense meanwhile
        }
        if ($link === null) {
            return in_array($transaction->type->value, ['obligation_out', 'obligation_in'], true) ? 'a loan or EMI plan' : null;
        }
        if ($link->loan_id) {
            return 'loan '.DB::table('loans')->where('id', $link->loan_id)->value('reference');
        }
        $emiId = $link->emi_id ?: DB::table('emi_installments')->where('id', $link->emi_installment_id)->value('emi_id');
        if ($emiId) {
            return 'EMI plan '.DB::table('emis')->where('id', $emiId)->value('reference');
        }
        $subscription = DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')
            ->where('c.id', $link->subscription_charge_id)->value('s.reference');

        return 'subscription '.$subscription;
    }

    /**
     * Entries that only go to the Recycle Bin with their loan or plan: the money lent, borrowed or credited by
     * a lender (disbursement), the purchases an EMI plan paid for (D-07), and EMI prepayments and foreclosures.
     */
    public static function deletableOnlyWithOwner(Transaction $transaction): ?string
    {
        if ($transaction->funding_emi_id) {
            return self::ownerOf($transaction);
        }
        // The money a loan or plan started with, and an EMI prepayment or foreclosure (the schedule was worked
        // out again from it), cannot be taken away on their own.
        $disbursement = DB::table('obligation_payments')->where('user_id', $transaction->user_id)->where('transaction_id', $transaction->getKey())
            ->where(fn ($q) => $q->where('purpose', 'disbursement')->orWhereNotNull('emi_id'))->exists();

        return $disbursement ? self::ownerOf($transaction) : null;
    }
}
