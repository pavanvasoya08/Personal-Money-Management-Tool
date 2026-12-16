<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Planning\BudgetFigures;
use App\Services\Planning\PeriodCalculator;
use App\Support\Money;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Expense analytics (MRD module 18): where the money went in a period — net expense by main category and
 * subcategory, by payment method and by account or card (each adding up to the period's net expense), the
 * monthly trend of the period, the top categories month by month, and the largest single expenses. Every figure
 * comes from PeriodTotals and Breakdown; nothing here has a rule of its own.
 */
final class ExpenseAnalytics
{
    /** Categories drawn in the month-by-month chart; the rest are added together as "Everything else". */
    public const TOP_CATEGORIES = 5;

    public function __construct(
        private readonly PeriodTotals $totals,
        private readonly Breakdown $breakdown,
        private readonly PeriodCalculator $periods,
        private readonly BudgetFigures $budgets,
    ) {}

    /** @return array<string, mixed> */
    public function for(User $user, ReportPeriod $period): array
    {
        $p = $period->period;
        $userId = (string) $user->getKey();
        $categories = $this->breakdown->for($user, 'expense', 'category', $p->start, $p->end);

        $months = [];
        $top = array_slice(array_filter($categories, fn ($c) => $c['key'] !== '' && ! Money::isNegative($c['amount'])), 0, self::TOP_CATEGORIES);
        $topKeys = array_column($top, 'key');
        $month = $this->periods->containing('monthly', $p->start, $this->budgets->fyStart($userId));
        while ($month->start <= $p->end) {
            $from = max($month->start, $p->start);
            $to = min($month->end, $p->end);
            $byCategory = array_column($this->breakdown->for($user, 'expense', 'category', $from, $to), 'amount', 'key');
            $monthExpense = $this->totals->forPeriod($user, $from, $to)['expense'];
            $other = $monthExpense;
            $split = [];
            foreach ($topKeys as $key) {
                $split[$key] = $byCategory[$key] ?? '0.00';
                $other = Money::subtract($other, $split[$key]);
            }
            $months[] = ['label' => (new DateTimeImmutable($month->start))->format('M Y'), 'from' => $from, 'to' => $to,
                'expense' => $monthExpense, 'categories' => $split, 'other' => $other];
            $month = $this->periods->next('monthly', $month, $this->budgets->fyStart($userId));
        }

        return [
            'totals' => $this->totals->forPeriod($user, $p->start, $p->end),
            'categories' => $categories,
            'subcategories' => $this->breakdown->for($user, 'expense', 'subcategory', $p->start, $p->end),
            'methods' => $this->breakdown->for($user, 'expense', 'payment_method', $p->start, $p->end),
            'holdings' => $this->breakdown->for($user, 'expense', 'holding', $p->start, $p->end),
            'months' => $months,
            'top' => $top,
            'largest' => $this->largest($userId, $p->start, $p->end),
        ];
    }

    /** The largest completed expenses of the period (amount as recorded, before any refund). @return list<object> */
    private function largest(string $userId, string $fromDate, string $toDate, int $limit = 10): array
    {
        $tz = Clock::timezone($userId);

        return DB::table('transactions as t')->leftJoin('categories as c', 'c.id', '=', 't.category_id')
            ->where('t.user_id', $userId)->whereNull('t.deleted_at')->where('t.status', 'completed')->where('t.type', 'expense')
            ->where('t.occurred_at', '>=', UserTime::localDayStartUtc($fromDate, $tz)->format('Y-m-d H:i:s'))
            ->where('t.occurred_at', '<', UserTime::localDayStartUtc((new DateTimeImmutable($toDate))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s'))
            ->orderByDesc('t.amount')->orderByDesc('t.occurred_at')->limit($limit)
            ->get(['t.reference', 't.description', 't.amount', 't.occurred_at', 't.is_split', 'c.name as category'])->all();
    }

    /** Chart.js config: the top categories stacked month by month. */
    public static function chart(array $analytics): array
    {
        $datasets = [];
        foreach ($analytics['top'] as $category) {
            $datasets[] = ['label' => $category['name'], 'data' => array_map(fn ($m) => (float) $m['categories'][$category['key']], $analytics['months']), 'stack' => 'expense'];
        }
        $datasets[] = ['label' => 'Everything else', 'data' => array_map(fn ($m) => (float) $m['other'], $analytics['months']), 'stack' => 'expense'];

        return ['type' => 'bar', 'data' => ['labels' => array_column($analytics['months'], 'label'), 'datasets' => $datasets],
            'options' => ['scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true]]]];
    }
}
