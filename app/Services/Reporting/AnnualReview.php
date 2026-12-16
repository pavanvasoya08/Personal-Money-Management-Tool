<?php

namespace App\Services\Reporting;

use App\Models\Budget;
use App\Models\User;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Obligations\ObligationLinks;
use App\Services\Planning\BudgetFigures;
use App\Services\Planning\PeriodCalculator;
use App\Support\Money;
use App\Support\Period;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Annual financial review (MRD Part 17; Financial Calculation Rules, "Annual financial review"), calculated
 * live for a chosen financial or calendar year:
 *
 * - totals and the monthly trend of income, net expense and savings (PeriodTotals)
 * - top expense and income categories (Breakdown)
 * - net worth at the start of the year (end of the day before it) and at its end — or today, while the year is
 *   still running (NetWorth::at)
 * - debt paid down (principal parts of loan and EMI payments made), interest and fees paid, interest received
 * - goals: saved at the end of the year, added during it, progress then
 * - budgets: each budget period inside the year with its limit, spent and remaining (never added together)
 */
final class AnnualReview
{
    public const TYPES = ['fy' => 'Financial year', 'year' => 'Calendar year'];

    public function __construct(
        private readonly PeriodTotals $totals,
        private readonly Breakdown $breakdown,
        private readonly NetWorth $netWorth,
        private readonly PeriodCalculator $periods,
        private readonly BudgetFigures $budgets,
    ) {}

    /** The year to review: ?type=fy|year and ?year=<start year>; defaults to the current financial year. */
    public function year(array $input, string $userId): array
    {
        $type = array_key_exists((string) ($input['type'] ?? ''), self::TYPES) ? (string) $input['type'] : 'fy';
        $fy = $this->budgets->fyStart($userId);
        $today = Clock::today($userId);
        $year = is_numeric($input['year'] ?? null) && (int) $input['year'] >= 1970 && (int) $input['year'] <= 2100 ? (int) $input['year'] : null;
        $at = $year === null ? $today : sprintf('%04d-%02d-01', $year, $type === 'fy' ? $fy : 1);
        $period = $this->periods->containing($type === 'fy' ? 'financial_year' : 'yearly', $at, $fy);

        return ['type' => $type, 'period' => $period, 'start_year' => (int) substr($period->start, 0, 4)];
    }

    /** @return array<string, mixed> */
    public function for(User $user, Period $year): array
    {
        $userId = (string) $user->getKey();
        $today = Clock::today($userId);
        $end = min($year->end, $today);
        $running = $year->end > $today;
        $before = (new DateTimeImmutable($year->start))->modify('-1 day')->format('Y-m-d');

        $months = [];
        $month = $this->periods->containing('monthly', $year->start, 1);
        while ($month->start <= $year->end) {
            $t = $this->totals->forPeriod($user, $month->start, $month->end);
            $months[] = ['label' => (new DateTimeImmutable($month->start))->format('M Y'), 'from' => $month->start, 'income' => $t['income'], 'expense' => $t['expense'], 'savings' => $t['net'], 'future' => $month->start > $today];
            $month = $this->periods->next('monthly', $month, 1);
        }

        $started = $year->start <= $today;
        $worthStart = $this->netWorth->at($user, $before);
        $worthEnd = $started ? $this->netWorth->at($user, $end) : $worthStart;

        return [
            'year' => $year,
            'running' => $running,
            'as_of' => $end,
            'totals' => $this->totals->forPeriod($user, $year->start, $year->end),
            'months' => $months,
            'expense_categories' => array_slice($this->breakdown->for($user, 'expense', 'category', $year->start, $year->end), 0, 10),
            'income_categories' => array_slice($this->breakdown->for($user, 'income', 'category', $year->start, $year->end), 0, 5),
            'net_worth' => [
                'start' => $worthStart['net_worth'], 'end' => $worthEnd['net_worth'], 'start_date' => $before, 'end_date' => $end,
                'change' => Money::subtract($worthEnd['net_worth'], $worthStart['net_worth']),
                'assets_start' => $worthStart['assets'], 'assets_end' => $worthEnd['assets'], 'liabilities_start' => $worthStart['liabilities'], 'liabilities_end' => $worthEnd['liabilities'],
            ],
            'debt' => $this->debt($userId, $year),
            'goals' => $this->goals($userId, $year, $end),
            'budgets' => $this->budgetResults($user, $year, $today),
        ];
    }

    /** @return array{principal: string, interest: string, fees: string, interest_received: string} */
    private function debt(string $userId, Period $year): array
    {
        $tz = Clock::timezone($userId);
        $row = ObligationLinks::live($userId)
            ->where('t.occurred_at', '>=', UserTime::localDayStartUtc($year->start, $tz)->format('Y-m-d H:i:s'))
            ->where('t.occurred_at', '<', UserTime::localDayStartUtc($year->endExclusive(), $tz)->format('Y-m-d H:i:s'))
            ->selectRaw("COALESCE(SUM(CASE WHEN t.type = 'obligation_out' THEN op.principal_part END), 0) AS principal, "
                ."COALESCE(SUM(CASE WHEN t.type = 'obligation_out' THEN op.interest_part END), 0) AS interest, "
                ."COALESCE(SUM(CASE WHEN t.type = 'obligation_out' THEN op.fee_part END), 0) AS fees, "
                ."COALESCE(SUM(CASE WHEN t.type = 'obligation_in' AND op.purpose <> 'disbursement' THEN op.interest_part END), 0) AS received")
            ->whereIn('op.purpose', ObligationLinks::PAID_PURPOSES)->first();

        return ['principal' => Money::normalize((string) $row->principal), 'interest' => Money::normalize((string) $row->interest), 'fees' => Money::normalize((string) $row->fees), 'interest_received' => Money::normalize((string) $row->received)];
    }

    /** @return list<array<string, mixed>> */
    private function goals(string $userId, Period $year, string $end): array
    {
        $tz = Clock::timezone($userId);
        $from = UserTime::localDayStartUtc($year->start, $tz)->format('Y-m-d H:i:s');
        $until = UserTime::localDayStartUtc((new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');
        $sums = DB::table('goal_contributions')->where('user_id', $userId)->whereNull('deleted_at')->where('occurred_at', '<', $until)->groupBy('goal_id')
            ->selectRaw("goal_id, SUM(CASE WHEN direction = 'contribution' THEN amount ELSE -amount END) AS saved, "
                ."SUM(CASE WHEN direction = 'contribution' AND occurred_at >= ? THEN amount ELSE 0 END) AS added", [$from])->get()->keyBy('goal_id');

        return DB::table('goals')->where('user_id', $userId)->whereNull('deleted_at')->where('created_at', '<', $until)->orderBy('name')
            ->get(['id', 'reference', 'name', 'target_amount', 'target_date', 'status'])->map(function ($g) use ($sums) {
                $saved = Money::normalize((string) ($sums[$g->id]->saved ?? '0'));

                return ['name' => $g->name, 'reference' => $g->reference, 'target' => Money::normalize((string) $g->target_amount), 'target_date' => $g->target_date,
                    'saved' => $saved, 'added' => Money::normalize((string) ($sums[$g->id]->added ?? '0')),
                    'progress' => Money::percentOfDecimal($saved, (string) $g->target_amount), 'bar' => min(100, Money::percentOf($saved, (string) $g->target_amount))];
            })->all();
    }

    /** Each budget's periods inside the year that have started, with their figures. @return list<array<string, mixed>> */
    private function budgetResults(User $user, Period $year, string $today): array
    {
        $fy = $this->budgets->fyStart((string) $user->getKey());
        $out = [];
        foreach (Budget::query()->ownedBy($user)->orderBy('name')->get() as $budget) {
            $first = $this->budgets->firstPeriod($budget);
            $periods = [];
            if (! $budget->repeats || $budget->period_type === 'custom') {
                if ($first->start <= $year->end && $first->end >= $year->start && $first->start <= $today) {
                    $periods[] = $first;
                }
            } else {
                $p = $this->periods->containing($budget->period_type, max($first->start, $year->start), $fy);
                while ($p->start <= $year->end && $p->start <= $today && count($periods) < 24) {
                    if ($p->end >= $first->start) {
                        $periods[] = $p;
                    }
                    $p = $this->periods->next($budget->period_type, $p, $fy);
                }
            }
            if ($periods === []) {
                continue;
            }
            $rows = array_map(fn (Period $p) => ['label' => $p->label, 'current' => $p->contains($today)] + $this->budgets->figures($budget, $p), $periods);
            $out[] = ['name' => $budget->name, 'reference' => $budget->reference, 'periods' => $rows, 'over' => count(array_filter($rows, fn ($r) => $r['over']))];
        }

        return $out;
    }

    /** Chart.js config for the monthly trend. */
    public static function chart(array $review): array
    {
        return LifetimeFigures::chart(['buckets' => $review['months']]);
    }
}
