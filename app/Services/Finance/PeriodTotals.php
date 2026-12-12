<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Support\Money;
use App\Support\UserTime;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Basic period totals (Financial Calculation Rules): only completed, non-deleted transactions whose
 * occurred_at falls inside the period count; a period runs from local midnight to local midnight in the
 * user's timezone. Transfers are never income or expense. Sums are done by MariaDB on DECIMAL values, so
 * nothing passes through floating point.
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
     *
     * @return array{income: string, expense: string, net: string, pending: int}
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
            "COALESCE(SUM(CASE WHEN type = 'income' THEN amount END), 0) AS income, COALESCE(SUM(CASE WHEN type = 'expense' THEN amount END), 0) AS expense, "
            ."COALESCE(SUM(CASE WHEN type = 'income' THEN amount WHEN type = 'expense' THEN -amount END), 0) AS net"
        )->first();

        return [
            'income' => Money::normalize((string) $row->income),
            'expense' => Money::normalize((string) $row->expense),
            'net' => Money::normalize((string) $row->net),
            'pending' => (clone $base)->where('status', 'pending')->count(),
        ];
    }

    private function timezone(User $user): string
    {
        return (string) (DB::table('user_settings')->where('user_id', $user->getKey())->value('timezone') ?: config('pmm.default_user_timezone'));
    }
}
