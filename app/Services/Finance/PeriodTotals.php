<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Services\Obligations\Clock;
use App\Support\Money;
use App\Support\UserTime;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Basic period totals (Financial Calculation Rules): only completed, non-deleted transactions whose
 * occurred_at falls inside the period count; a period runs from local midnight to local midnight in the
 * user's timezone. Transfers are never income or expense. A refund reduces expense in the period it happens
 * (D-08): gross expense − refunds = net expense, and headline "Expenses" figures use net expense. A split
 * transaction counts once, by its parent amount. Loan and EMI entries add only their interest (income or expense)
 * and fee parts (expense), never their principal. Sums are done by MariaDB on DECIMAL values, so nothing passes
 * through floating point.
 */
final class PeriodTotals
{
    /**
     * @return array{from: string, to: string, label: string} local dates of the current calendar month
     */
    public function currentMonth(User $user): array
    {
        $tz = $this->timezone($user);
        $today = new DateTimeImmutable('now', new DateTimeZone($tz));

        return ['from' => $today->format('Y-m-01'), 'to' => $today->format('Y-m-t'), 'label' => $today->format('F Y')];
    }

    /**
     * Income, expense and net for the user (optionally for one account) between two local dates (inclusive).
     * 'expense' is net expense; 'gross_expense' and 'refunds' show how it was reached.
     *
     * @return array{income: string, expense: string, gross_expense: string, refunds: string, net: string, pending: int}
     */
    public function forPeriod(User $user, string $fromDate, string $toDate, ?string $accountId = null): array
    {
        $tz = $this->timezone($user);
        $from = UserTime::localDayStartUtc($fromDate, $tz)->format('Y-m-d H:i:s');
        $to = UserTime::localDayStartUtc((new DateTimeImmutable($toDate))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');

        $base = DB::table('transactions')->where('user_id', $user->getKey())->whereNull('deleted_at')
            ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to)
            ->when($accountId, fn ($q) => $q->where('source_account_id', $accountId));

        $row = (clone $base)->where('status', 'completed')->selectRaw(
            "COALESCE(SUM(CASE WHEN type = 'income' THEN amount END), 0) AS income, COALESCE(SUM(CASE WHEN type = 'expense' THEN amount END), 0) AS gross, "
            ."COALESCE(SUM(CASE WHEN type = 'refund' THEN amount END), 0) AS refunds"
        )->first();
        // Loans and EMI (Phase 9): only interest received is income; only interest and fees paid are expense.
        // Principal never is. The parts come from the obligation links of completed, non-deleted entries.
        $parts = DB::table('obligation_payments as op')
            ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'op.transaction_id')->on('t.user_id', '=', 'op.user_id'))
            ->where('op.user_id', $user->getKey())->whereNull('op.deleted_at')->whereNull('t.deleted_at')->where('t.status', 'completed')
            ->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $to)
            ->when($accountId, fn ($q) => $q->where('t.source_account_id', $accountId))
            ->selectRaw("COALESCE(SUM(CASE WHEN t.type = 'obligation_in' THEN op.interest_part END), 0) AS earned, "
                ."COALESCE(SUM(CASE WHEN t.type = 'obligation_out' THEN op.interest_part + op.fee_part END), 0) AS paid")
            ->first();
        $row->income = Money::add((string) $row->income, (string) $parts->earned);
        $row->gross = Money::add((string) $row->gross, (string) $parts->paid);
        $net = Money::subtract((string) $row->gross, (string) $row->refunds);

        return [
            'income' => Money::normalize((string) $row->income),
            'expense' => $net,
            'gross_expense' => Money::normalize((string) $row->gross),
            'refunds' => Money::normalize((string) $row->refunds),
            'net' => Money::subtract((string) $row->income, $net),
            'pending' => (clone $base)->where('status', 'pending')->count(),
        ];
    }

    /** Completed, non-deleted entries of the user between two local dates (inclusive). */
    public function completedCount(User $user, string $fromDate, string $toDate): int
    {
        $tz = $this->timezone($user);
        $from = UserTime::localDayStartUtc($fromDate, $tz)->format('Y-m-d H:i:s');
        $to = UserTime::localDayStartUtc((new DateTimeImmutable($toDate))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');

        return DB::table('transactions')->where('user_id', $user->getKey())->whereNull('deleted_at')->where('status', 'completed')
            ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to)->count();
    }

    private function timezone(User $user): string
    {
        return Clock::timezone((string) $user->getKey());
    }
}
