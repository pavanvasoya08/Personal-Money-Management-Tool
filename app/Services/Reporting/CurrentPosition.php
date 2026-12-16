<?php

namespace App\Services\Reporting;

use App\Models\Budget;
use App\Models\Goal;
use App\Models\User;
use App\Services\Planning\BudgetFigures;
use App\Support\Money;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The current financial position on the dashboard (MRD Part 13): cash and bank balances, card outstanding,
 * receivables, payables and net worth (all from NetWorth), plus remaining EMI, active subscriptions and their
 * estimated monthly cost, active recurring rules, budgets this period and goal progress.
 *
 * - remaining EMI = Σ (amount due − amount paid) over unpaid installments of active plans; it includes future
 *   interest, so it is shown apart from net worth (Financial Calculation Rules, EMI)
 * - monthly subscription cost = Σ amount × monthly factor over active subscriptions (weekly 52 ÷ 12, monthly 1,
 *   quarterly 1 ÷ 3, half-yearly 1 ÷ 6, yearly 1 ÷ 12, custom 30.4375 ÷ cycle days), worked out exactly and rounded
 *   half up once; an estimate, never added to expenses
 * - budgets are shown one by one and never added together (T-32)
 */
final class CurrentPosition
{
    public function __construct(private readonly NetWorth $netWorth, private readonly BudgetFigures $budgets) {}

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $userId = (string) $user->getKey();
        $can = fn (string $key) => Gate::forUser($user)->allows($key);
        $worth = $this->netWorth->for($user);

        $remainingEmi = DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')
            ->where('i.user_id', $userId)->whereNull('i.deleted_at')->whereNull('e.deleted_at')->where('e.status', 'active')
            ->whereNotIn('i.status', ['paid', 'waived'])->selectRaw('COALESCE(SUM(i.amount_due - i.amount_paid), 0) AS v')->value('v');

        $subscriptions = DB::table('subscriptions')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'active')->get(['amount', 'billing_cycle', 'cycle_days']);

        return [
            'net_worth' => $worth,
            'cash' => $worth['groups']['cash']['total'],
            'bank' => $worth['groups']['bank']['total'],
            'card_outstanding' => $worth['groups']['card_outstanding']['total'],
            'receivables' => $worth['groups']['receivables']['total'],
            'payables' => $worth['groups']['payables']['total'],
            'emi_principal' => $worth['groups']['emi']['total'],
            'remaining_emi' => $can('emi.view') ? Money::normalize((string) $remainingEmi) : null,
            'subscriptions' => $can('subscriptions.view') ? ['count' => $subscriptions->count(), 'monthly_cost' => self::monthlyCost($subscriptions->all())] : null,
            'recurring' => $can('recurring.view') ? DB::table('recurring_rules')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'active')->count() : null,
            'pending' => DB::table('transactions')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'pending')->count(),
            'budgets' => $can('budgets.view') ? $this->budgetRows($user) : null,
            'goals' => $can('goals.view') ? $this->goalRows($user) : null,
        ];
    }

    /**
     * Estimated monthly cost of subscriptions (objects with amount, billing_cycle, cycle_days).
     *
     * @param  list<object>  $subscriptions
     */
    public static function monthlyCost(array $subscriptions): string
    {
        $sum = BigRational::of(0);
        foreach ($subscriptions as $s) {
            $factor = match ($s->billing_cycle) {
                'weekly' => BigRational::of('52/12'),
                'quarterly' => BigRational::of('1/3'),
                'half_yearly' => BigRational::of('1/6'),
                'yearly' => BigRational::of('1/12'),
                'custom_days' => BigRational::of('30.4375')->dividedBy(max(1, (int) $s->cycle_days)),
                default => BigRational::of(1),
            };
            $sum = $sum->plus($factor->multipliedBy(Money::normalize((string) $s->amount)));
        }

        return (string) $sum->toScale(2, RoundingMode::HalfUp);
    }

    /** Active budgets in their current period (at most $limit), most used first. @return list<array<string, mixed>> */
    private function budgetRows(User $user, int $limit = 4): array
    {
        $rows = [];
        foreach (Budget::query()->ownedBy($user)->where('status', 'active')->orderBy('name')->get() as $budget) {
            $at = $this->budgets->periodFor($budget);
            if ($at['state'] !== 'current') {
                continue;
            }
            $rows[] = ['name' => $budget->name, 'reference' => $budget->reference, 'period' => $at['period']->label] + $this->budgets->figures($budget, $at['period']);
        }
        usort($rows, fn ($a, $b) => [$b['over'], (float) $b['progress']] <=> [$a['over'], (float) $a['progress']]);

        return array_slice($rows, 0, $limit);
    }

    /** Active goals (at most $limit), nearest target date first. @return list<array<string, mixed>> */
    private function goalRows(User $user, int $limit = 4): array
    {
        return Goal::query()->ownedBy($user)->where('status', 'active')->orderByRaw('target_date IS NULL')->orderBy('target_date')->orderBy('name')
            ->limit($limit)->get()->map(fn (Goal $g) => [
                'name' => $g->name, 'reference' => $g->reference, 'target' => Money::normalize((string) $g->target_amount),
                'saved' => Money::normalize((string) $g->saved_amount), 'target_date' => $g->target_date?->format('Y-m-d'),
                'progress' => Money::compare((string) $g->target_amount, '0') > 0 ? Money::percentOfDecimal((string) $g->saved_amount, (string) $g->target_amount) : '0.0',
                'bar' => Money::compare((string) $g->target_amount, '0') > 0 ? min(100, Money::percentOf((string) $g->saved_amount, (string) $g->target_amount)) : 0,
            ])->all();
    }
}
