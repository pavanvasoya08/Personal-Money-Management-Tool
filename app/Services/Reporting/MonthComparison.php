<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Support\Money;
use App\Support\Period;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Month-to-month comparison (MRD Part 17; Financial Calculation Rules, "Month-to-month comparison"):
 *
 *   change = this month − comparison month
 *   % change = change ÷ |comparison month| × 100, one decimal, half up; "new" when the comparison month is 0
 *
 * for income, net expense and savings, for every income and expense category (main or subcategory, the union
 * of both months), and for financial activity (completed entries by type, and pending entries). Figures come
 * from PeriodTotals and Breakdown.
 */
final class MonthComparison
{
    public const ACTIVITY_TYPES = ['income' => 'Income entries', 'expense' => 'Expense entries', 'refund' => 'Refunds', 'transfer' => 'Transfers', 'obligation_out' => 'Loan and EMI payments out', 'obligation_in' => 'Loan money in'];

    public function __construct(private readonly PeriodTotals $totals, private readonly Breakdown $breakdown) {}

    /** "YYYY-MM" → the calendar month, or null. */
    public static function month(mixed $value): ?Period
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value) || (int) substr($value, 0, 4) < 1970 || (int) substr($value, 0, 4) > 2100) {
            return null;
        }
        $start = new DateTimeImmutable($value.'-01');

        return new Period($start->format('Y-m-d'), $start->format('Y-m-t'), $start->format('F Y'));
    }

    /** The months to compare: ?month (default this month) against ?with (default the month before it). @return array{0: Period, 1: Period} */
    public static function months(array $input, string $userId): array
    {
        $current = self::month($input['month'] ?? null) ?? self::month(substr(Clock::today($userId), 0, 7));
        $with = self::month($input['with'] ?? null) ?? self::month((new DateTimeImmutable($current->start))->modify('-1 month')->format('Y-m'));

        return [$current, $with];
    }

    /** @return array<string, mixed> */
    public function compare(User $user, Period $month, Period $with, string $dimension = 'category'): array
    {
        $dimension = in_array($dimension, ['category', 'subcategory'], true) ? $dimension : 'category';
        $a = $this->totals->forPeriod($user, $month->start, $month->end);
        $b = $this->totals->forPeriod($user, $with->start, $with->end);

        return [
            'month' => $month,
            'with' => $with,
            'dimension' => $dimension,
            'totals' => [
                'income' => self::row('Income', $a['income'], $b['income']),
                'expense' => self::row('Net expense', $a['expense'], $b['expense']),
                'savings' => self::row('Savings', $a['net'], $b['net']),
            ],
            'expense' => $this->categories($user, 'expense', $dimension, $month, $with),
            'income' => $this->categories($user, 'income', $dimension, $month, $with),
            'activity' => $this->activity($user, $month, $with),
        ];
    }

    /** @return array{name: string, current: string, previous: string, change: string, percent: ?string} */
    public static function row(string $name, string $current, string $previous): array
    {
        $change = Money::subtract($current, $previous);

        return ['name' => $name, 'current' => Money::normalize($current), 'previous' => Money::normalize($previous), 'change' => $change, 'percent' => Money::percentChange($change, $previous)];
    }

    /** @return list<array<string, mixed>> largest current amount first */
    private function categories(User $user, string $kind, string $dimension, Period $month, Period $with): array
    {
        $a = $this->breakdown->for($user, $kind, $dimension, $month->start, $month->end);
        $b = $this->breakdown->for($user, $kind, $dimension, $with->start, $with->end);
        $names = array_column($a, 'name', 'key') + array_column($b, 'name', 'key');
        $current = array_column($a, 'amount', 'key');
        $previous = array_column($b, 'amount', 'key');
        $rows = [];
        foreach ($names as $key => $name) {
            $rows[] = ['key' => (string) $key] + self::row($name, $current[$key] ?? '0.00', $previous[$key] ?? '0.00');
        }
        usort($rows, fn ($x, $y) => Money::compare($y['current'], $x['current']) ?: Money::compare($y['previous'], $x['previous']) ?: strcmp($x['name'], $y['name']));

        return $rows;
    }

    /** @return list<array{name: string, current: int, previous: int, change: int}> */
    private function activity(User $user, Period $month, Period $with): array
    {
        $count = function (Period $p) use ($user): array {
            $tz = Clock::timezone((string) $user->getKey());
            $rows = DB::table('transactions')->where('user_id', $user->getKey())->whereNull('deleted_at')
                ->where('occurred_at', '>=', UserTime::localDayStartUtc($p->start, $tz)->format('Y-m-d H:i:s'))
                ->where('occurred_at', '<', UserTime::localDayStartUtc($p->endExclusive(), $tz)->format('Y-m-d H:i:s'))
                ->whereIn('status', ['completed', 'pending'])->groupBy('status', 'type')->selectRaw('status, type, COUNT(*) AS n')->get();
            $out = ['pending' => 0];
            foreach ($rows as $r) {
                if ($r->status === 'pending') {
                    $out['pending'] += (int) $r->n;
                } else {
                    $out[$r->type] = (int) $r->n;
                }
            }

            return $out;
        };
        $a = $count($month);
        $b = $count($with);
        $rows = [];
        foreach (self::ACTIVITY_TYPES + ['pending' => 'Pending entries (not counted)'] as $key => $label) {
            $rows[] = ['name' => $label, 'current' => $a[$key] ?? 0, 'previous' => $b[$key] ?? 0, 'change' => ($a[$key] ?? 0) - ($b[$key] ?? 0)];
        }

        return $rows;
    }
}
