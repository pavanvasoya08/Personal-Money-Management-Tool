<?php

namespace App\Services\Planning;

use App\Models\Budget;
use App\Models\User;
use App\Services\Finance\CategoryTotals;
use App\Support\Money;
use App\Support\Period;
use App\Support\UserTime;
use Illuminate\Support\Facades\DB;

/**
 * Budget figures for one period (Financial Calculation Rules, Budgets). Budgets store limits only; spending is
 * always calculated from transactions through the shared CategoryTotals service:
 *
 * - spent on a line = completed expense rows in its category and its subcategories in the period, less refunds
 *   in that period (split transactions count through their split rows, D-08 refund month);
 * - pending, failed, cancelled and deleted entries, transfers (card bill payments included) and principal
 *   repayments are never budget spending;
 * - a budget's spent = the sum of its lines, or all expense spending when it has only a total limit;
 * - limit = the total limit when set, otherwise the sum of the line limits;
 * - remaining = limit − spent (can go below zero); progress = spent ÷ limit × 100, to one decimal.
 */
final class BudgetFigures
{
    public function __construct(
        private readonly CategoryTotals $totals,
        private readonly PeriodCalculator $periods,
    ) {}

    /**
     * The period a budget is in on the user's local $today: the period containing today for a repeating budget
     * (or its first period while that is still ahead), otherwise its own dates.
     *
     * @return array{period: Period, state: string} state: current, upcoming or ended
     */
    public function periodFor(Budget $budget, ?string $today = null): array
    {
        $today ??= $this->today((string) $budget->user_id);
        $first = $this->firstPeriod($budget);

        if ($today < $first->start) {
            return ['period' => $first, 'state' => 'upcoming'];
        }
        if (! $budget->repeats || $budget->period_type === 'custom') {
            return ['period' => $first, 'state' => $today > $first->end ? 'ended' : 'current'];
        }

        return ['period' => $this->periods->containing($budget->period_type, $today, $this->fyStart((string) $budget->user_id)), 'state' => 'current'];
    }

    /** The budget's first period, from its stored dates. */
    public function firstPeriod(Budget $budget): Period
    {
        $start = $budget->start_date->format('Y-m-d');
        $end = $budget->end_date->format('Y-m-d');
        $label = $budget->period_type === 'custom'
            ? (new Period($start, $end, ''))->range()
            : $this->periods->containing($budget->period_type, $start, $this->fyStart((string) $budget->user_id))->label;

        return new Period($start, $end, $label);
    }

    /**
     * Figures for $period.
     *
     * @return array{limit: string, spent: string, remaining: string, progress: string, bar: int, over: bool,
     *               lines: list<array{category_id: string, name: string, limit: string, spent: string, remaining: string, progress: string, bar: int, over: bool}>}
     */
    public function figures(Budget $budget, Period $period): array
    {
        $owner = (string) $budget->user_id;
        $byCategory = $this->totals->forPeriod(User::query()->findOrFail($owner), 'expense', $period->start, $period->end);

        $lines = DB::table('budget_lines as l')->join('categories as c', 'c.id', '=', 'l.category_id')
            ->leftJoin('categories as p', 'p.id', '=', 'c.parent_id')
            ->where('l.user_id', $owner)->where('l.budget_id', $budget->getKey())->whereNull('l.deleted_at')
            ->orderBy('c.name')->get(['l.category_id', 'l.limit_amount', 'c.name', 'p.name as parent_name']);
        $children = DB::table('categories')->where('user_id', $owner)->whereIn('parent_id', $lines->pluck('category_id'))
            ->get(['id', 'parent_id'])->groupBy('parent_id');

        $rows = [];
        $spentTotal = '0.00';
        $lineLimits = '0.00';
        foreach ($lines as $line) {
            $spent = $byCategory[$line->category_id] ?? '0.00';
            foreach ($children->get($line->category_id, collect()) as $child) {
                $spent = Money::add($spent, $byCategory[$child->id] ?? '0.00');
            }
            $limit = Money::normalize((string) $line->limit_amount);
            $rows[] = ['category_id' => (string) $line->category_id, 'name' => ($line->parent_name ? $line->parent_name.' › ' : '').$line->name] + self::measure($limit, $spent);
            $spentTotal = Money::add($spentTotal, $spent);
            $lineLimits = Money::add($lineLimits, $limit);
        }
        if ($rows === []) {
            $spentTotal = array_reduce($byCategory, fn (string $sum, string $v) => Money::add($sum, $v), '0.00');
        }
        $limit = $budget->total_limit !== null ? Money::normalize((string) $budget->total_limit) : $lineLimits;

        return self::measure($limit, $spentTotal) + ['lines' => $rows];
    }

    /**
     * Remaining, progress (one decimal, half up) and a 0–100 bar width for a limit and an amount spent.
     *
     * @return array{limit: string, spent: string, remaining: string, progress: string, bar: int, over: bool}
     */
    public static function measure(string $limit, string $spent): array
    {
        $limitPaise = Money::paise($limit);
        $spentPaise = Money::paise($spent);
        $tenths = $limitPaise > 0 ? intdiv(max(0, $spentPaise) * 2000 + $limitPaise, $limitPaise * 2) : 0;

        return [
            'limit' => Money::normalize($limit),
            'spent' => Money::normalize($spent),
            'remaining' => Money::subtract($limit, $spent),
            'progress' => intdiv($tenths, 10).'.'.($tenths % 10),
            'bar' => min(100, intdiv($tenths, 10)),
            'over' => $spentPaise > $limitPaise,
        ];
    }

    public function today(string $userId): string
    {
        return UserTime::toLocal(now('UTC'), $this->timezone($userId))->format('Y-m-d');
    }

    public function fyStart(string $userId): int
    {
        return (int) (DB::table('user_settings')->where('user_id', $userId)->value('fy_start_month') ?: 4);
    }

    private function timezone(string $userId): string
    {
        return (string) (DB::table('user_settings')->where('user_id', $userId)->value('timezone') ?: config('pmm.default_user_timezone'));
    }
}
