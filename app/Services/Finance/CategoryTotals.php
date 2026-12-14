<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Support\Money;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Amounts by category for a period — the one shared place category figures come from (Financial Calculation
 * Rules, Splits: "No query sums both the parent and its splits"). A split transaction is read through its split
 * rows instead of its parent's empty category; any other transaction through its own category. A refund has its
 * expense's category (or split rows in the same proportions) and reduces that category in the period the refund
 * happens, so a category can show a negative net expense for a month (D-08). Only completed, non-deleted
 * transactions count. Later reports and budgets (Phases 8 and 11) read their category figures from here.
 */
final class CategoryTotals
{
    use Masters;

    /**
     * Net amount per category id for one kind ('expense': expenses minus refunds; 'income': income).
     *
     * @return array<string, string> category id => decimal string, largest first
     */
    public function forPeriod(User $user, string $kind, string $fromDate, string $toDate): array
    {
        $tz = $this->timezone($user);
        $from = UserTime::localDayStartUtc($fromDate, $tz)->format('Y-m-d H:i:s');
        $to = UserTime::localDayStartUtc((new DateTimeImmutable($toDate))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');
        $types = $kind === 'income' ? ['income'] : ['expense', 'refund'];

        $base = fn () => DB::table('transactions as t')
            ->where('t.user_id', $user->getKey())->whereNull('t.deleted_at')->where('t.status', 'completed')
            ->whereIn('t.type', $types)->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $to);
        $signed = "CASE WHEN t.type = 'refund' THEN -%s ELSE %s END";

        $whole = $base()->where('t.is_split', false)->whereNotNull('t.category_id')
            ->groupBy('t.category_id')->selectRaw('t.category_id AS category_id, SUM('.sprintf($signed, 't.amount', 't.amount').') AS total');
        $parts = $base()->where('t.is_split', true)
            ->join('transaction_splits as s', fn ($j) => $j->on('s.transaction_id', '=', 't.id')->on('s.user_id', '=', 't.user_id'))
            ->whereNull('s.deleted_at')
            ->groupBy('s.category_id')->selectRaw('s.category_id AS category_id, SUM('.sprintf($signed, 's.amount', 's.amount').') AS total');

        $totals = [];
        // Loans and EMI (Phase 9): interest and fee parts are reported under the system categories Interest
        // Paid, Loan Fees and Interest Received; obligation entries themselves carry no category.
        $system = DB::table('categories')->where('user_id', $user->getKey())->whereNotNull('system_key')->pluck('id', 'system_key');
        $obligation = DB::table('obligation_payments as op')
            ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'op.transaction_id')->on('t.user_id', '=', 'op.user_id'))
            ->where('op.user_id', $user->getKey())->whereNull('op.deleted_at')->whereNull('t.deleted_at')->where('t.status', 'completed')
            ->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $to)
            ->selectRaw("COALESCE(SUM(CASE WHEN t.type = 'obligation_out' THEN op.interest_part END), 0) AS interest_paid, "
                ."COALESCE(SUM(CASE WHEN t.type = 'obligation_out' THEN op.fee_part END), 0) AS fees, "
                ."COALESCE(SUM(CASE WHEN t.type = 'obligation_in' THEN op.interest_part END), 0) AS interest_received")->first();
        $add = $kind === 'income' ? ['interest_received' => $obligation->interest_received] : ['interest_paid' => $obligation->interest_paid, 'loan_fees' => $obligation->fees];
        foreach ($add as $key => $amount) {
            if (isset($system[$key]) && Money::compare((string) $amount, '0') !== 0) {
                $totals[$system[$key]] = Money::normalize((string) $amount);
            }
        }
        foreach ($whole->unionAll($parts)->get() as $row) {
            $totals[$row->category_id] = Money::add($totals[$row->category_id] ?? '0.00', (string) $row->total);
        }
        uasort($totals, fn ($a, $b) => Money::compare($b, $a));

        return $totals;
    }
}
