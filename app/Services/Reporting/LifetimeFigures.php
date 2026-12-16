<?php

namespace App\Services\Reporting;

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
 * Dashboard lifetime figures (MRD Part 13; Financial Calculation Rules, "Dashboard lifetime figures").
 *
 * Lifetime = every completed, non-deleted transaction from the user's first one up to the end of today in the
 * user's timezone; the selected report period never changes it. Income, net expense and savings come from
 * PeriodTotals — the same rules as every period total — so lifetime figures always equal the sum of the months.
 *
 * - payment method breakdown: net expense grouped by payment method (expenses, less refunds under the refund's
 *   method or else its expense's, plus interest and fee parts of loan and EMI payments); it adds up to net expense
 * - total lending / borrowing: principal ever lent / borrowed (loans not in the Recycle Bin, any status)
 * - EMI paid: amounts applied to installments; interest paid: interest parts of EMI and loan payments;
 *   subscription payments: amounts applied to charges; goal contributions: every contribution (not withdrawals)
 * - charts group by month, calendar year or financial year (the user's start month) on occurred_at
 */
final class LifetimeFigures
{
    public const GROUPINGS = ['month' => 'By month', 'year' => 'By calendar year', 'fy' => 'By financial year'];

    /** Monthly charts show at most this many recent months (the yearly views always cover the whole lifetime). */
    public const MAX_MONTHS = 60;

    public function __construct(
        private readonly PeriodTotals $totals,
        private readonly PeriodCalculator $periods,
        private readonly BudgetFigures $budgets,
        private readonly Breakdown $breakdown,
    ) {}

    /** The local date of the user's first completed transaction, or null when there is none. */
    public function firstDate(User $user): ?string
    {
        $first = DB::table('transactions')->where('user_id', $user->getKey())->whereNull('deleted_at')->where('status', 'completed')->min('occurred_at');

        return $first === null ? null : Clock::localDate((string) $first, (string) $user->getKey());
    }

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $userId = (string) $user->getKey();
        $today = Clock::today($userId);
        $first = $this->firstDate($user);
        $totals = $first !== null && $first <= $today
            ? $this->totals->forPeriod($user, $first, $today)
            : ['income' => '0.00', 'expense' => '0.00', 'gross_expense' => '0.00', 'refunds' => '0.00', 'net' => '0.00', 'pending' => 0];
        $until = $this->endOfDayUtc($today, $userId);

        $live = fn () => ObligationLinks::live($userId)->where('t.occurred_at', '<', $until);
        $loans = DB::table('loans')->where('user_id', $userId)->whereNull('deleted_at')->groupBy('direction')->selectRaw('direction, SUM(principal) AS total')->pluck('total', 'direction');

        return [
            'first_date' => $first,
            'today' => $today,
            'income' => $totals['income'],
            'expense' => $totals['expense'],
            'savings' => $totals['net'],
            'lending' => Money::normalize((string) ($loans['lent'] ?? '0')),
            'borrowing' => Money::normalize((string) ($loans['borrowed'] ?? '0')),
            'emi_paid' => Money::normalize((string) $live()->whereNotNull('op.emi_installment_id')->sum('op.amount_applied')),
            'interest_paid' => Money::normalize((string) $live()->where('t.type', 'obligation_out')->sum('op.interest_part')),
            'subscriptions_paid' => Money::normalize((string) $live()->whereNotNull('op.subscription_charge_id')->sum('op.amount_applied')),
            'goal_contributions' => Money::normalize((string) DB::table('goal_contributions')->where('user_id', $userId)->whereNull('deleted_at')
                ->where('direction', 'contribution')->where('occurred_at', '<', $until)->sum('amount')),
            'payment_methods' => $first !== null && $first <= $today ? $this->byPaymentMethod($user, $first, $today) : [],
        ];
    }

    /**
     * Net expense per payment method for a period (local dates, inclusive). Largest first; "Not recorded" holds
     * entries without a method. The amounts add up to PeriodTotals' net expense for the same period.
     *
     * @return list<array{id: ?string, name: string, amount: string}>
     */
    public function byPaymentMethod(User $user, string $fromDate, string $toDate): array
    {
        return array_map(fn (array $row) => ['id' => $row['key'] === '' ? null : $row['key'], 'name' => $row['name'], 'amount' => $row['amount']],
            $this->breakdown->for($user, 'expense', 'payment_method', $fromDate, $toDate));
    }

    /**
     * Income, net expense and savings per month, calendar year or financial year, from the first transaction to
     * today. Each bucket is a PeriodTotals period, so the buckets add up to the lifetime totals.
     *
     * @return array{grouping: string, truncated: bool, buckets: list<array{label: string, from: string, to: string, income: string, expense: string, savings: string}>}
     */
    public function trend(User $user, string $grouping): array
    {
        $grouping = array_key_exists($grouping, self::GROUPINGS) ? $grouping : 'month';
        $userId = (string) $user->getKey();
        $today = Clock::today($userId);
        $first = $this->firstDate($user);
        if ($first === null || $first > $today) {
            return ['grouping' => $grouping, 'truncated' => false, 'buckets' => []];
        }
        $type = ['month' => 'monthly', 'year' => 'yearly', 'fy' => 'financial_year'][$grouping];
        $fy = $this->budgets->fyStart($userId);

        $periods = [];
        $period = $this->periods->containing($type, $first, $fy);
        while ($period->start <= $today) {
            $periods[] = $period;
            $period = $this->periods->next($type, $period, $fy);
        }
        $truncated = count($periods) > self::MAX_MONTHS && $grouping === 'month';
        if ($truncated) {
            $periods = array_slice($periods, -self::MAX_MONTHS);
        }

        $buckets = array_map(function (Period $p) use ($user, $grouping): array {
            $t = $this->totals->forPeriod($user, $p->start, $p->end);
            $label = $grouping === 'month' ? (new DateTimeImmutable($p->start))->format('M Y') : $p->label;

            return ['label' => $label, 'from' => $p->start, 'to' => $p->end, 'income' => $t['income'], 'expense' => $t['expense'], 'savings' => $t['net']];
        }, $periods);

        return ['grouping' => $grouping, 'truncated' => $truncated, 'buckets' => $buckets];
    }

    /** Chart.js config for a trend (income and net expense bars, savings line). Figures come from the server. */
    public static function chart(array $trend): array
    {
        $labels = array_column($trend['buckets'], 'label');
        $values = fn (string $key) => array_map(fn ($b) => (float) $b[$key], $trend['buckets']);

        return [
            'type' => 'bar',
            'data' => [
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'Income', 'data' => $values('income')],
                    ['label' => 'Net expense', 'data' => $values('expense')],
                    ['label' => 'Savings', 'data' => $values('savings'), 'type' => 'line', 'tension' => 0.25, 'pointRadius' => 3],
                ],
            ],
        ];
    }

    private function endOfDayUtc(string $localDate, string $userId): string
    {
        return UserTime::localDayStartUtc((new DateTimeImmutable($localDate))->modify('+1 day')->format('Y-m-d'), Clock::timezone($userId))->format('Y-m-d H:i:s');
    }
}
