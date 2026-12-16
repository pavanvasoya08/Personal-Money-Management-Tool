<?php

namespace App\Services\Simulator;

use App\Models\User;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Obligations\ObligationLinks;
use App\Services\Reporting\Breakdown;
use App\Services\Reporting\NetWorth;
use App\Support\Amortization;
use App\Support\Money;
use App\Support\UserTime;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What If Financial Simulator (MRD Part 19; Financial Calculation Rules, "What If simulator").
 *
 * The baseline is the average of the last 3 completed months — income, net expense (and by category) — plus
 * current balances and active obligations. The user applies assumptions (income or expenses up or down by a
 * percentage or an amount, an extra EMI prepayment, an extra monthly goal contribution) and the simulator
 * projects month by month for up to 60 months with the same rules: EMI schedules (Amortization) regenerated
 * after a prepayment, savings added to cash, goals progressing.
 *
 * Projection, each month:
 *   income  = average income × (1 + income %) + extra income
 *   expense = average net expense other than loan and EMI interest and fees × (1 + expense %) + extra expense
 *   EMI     = each plan's next scheduled installment (interest + principal); a prepayment reduces principal
 *   savings = income − expense − EMI interest;   cash += income − expense − EMI paid − prepayment
 *   net worth += savings (principal payments move money from cash to debt, so they do not change net worth)
 *   goals: saved += average monthly contribution + extra (earmarked money: cash and net worth do not change)
 *
 * Read only: this class reads the shared services and returns arrays. It has no write path to any table; the
 * scenario's inputs and results are stored in what_if_scenarios by ScenarioManager, and nothing here creates a
 * reminder, alert or notification.
 */
final class WhatIfSimulator
{
    public const HORIZONS = [12 => '12 months', 24 => '2 years', 36 => '3 years', 60 => '5 years'];

    public const MODES = ['keep_emi' => 'Keep the EMI, finish sooner', 'keep_tenure' => 'Keep the tenure, lower the EMI'];

    public function __construct(private readonly PeriodTotals $totals, private readonly Breakdown $breakdown, private readonly NetWorth $netWorth) {}

    /** The real starting point. @return array<string, mixed> */
    public function baseline(User $user): array
    {
        $userId = (string) $user->getKey();
        $today = new DateTimeImmutable(Clock::today($userId));
        $from = $today->modify('first day of -3 months')->format('Y-m-d');
        $to = $today->modify('last day of previous month')->format('Y-m-d');
        $t = $this->totals->forPeriod($user, $from, $to);
        $tz = Clock::timezone($userId);
        $parts = ObligationLinks::live($userId)->where('t.type', 'obligation_out')
            ->where('t.occurred_at', '>=', UserTime::localDayStartUtc($from, $tz)->format('Y-m-d H:i:s'))
            ->where('t.occurred_at', '<', UserTime::localDayStartUtc((new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s'))
            ->selectRaw('COALESCE(SUM(op.interest_part + op.fee_part), 0) AS v')->value('v');
        $worth = $this->netWorth->for($user);

        $emis = DB::table('emis')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'active')->where('outstanding_principal', '>', 0)->orderBy('name')
            ->get(['id', 'reference', 'name', 'source', 'interest_rate_annual', 'emi_amount', 'outstanding_principal']);
        $left = $emis->isEmpty() ? collect() : DB::table('emi_installments')->whereIn('emi_id', $emis->pluck('id'))->whereNull('deleted_at')
            ->whereNotIn('status', ['paid', 'waived'])->groupBy('emi_id')->selectRaw('emi_id, COUNT(*) AS n')->pluck('n', 'emi_id');
        $goalSaved = DB::table('goal_contributions')->where('user_id', $userId)->whereNull('deleted_at')
            ->where('occurred_at', '>=', UserTime::localDayStartUtc($from, $tz)->format('Y-m-d H:i:s'))
            ->where('occurred_at', '<', UserTime::localDayStartUtc((new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s'))
            ->groupBy('goal_id')->selectRaw("goal_id, SUM(CASE WHEN direction = 'contribution' THEN amount ELSE -amount END) AS v")->pluck('v', 'goal_id');

        return [
            'taken_on' => $today->format('Y-m-d'),
            'months' => [$from, $to],
            'income' => self::third($t['income']),
            'expense' => self::third($t['expense']),
            'interest_and_fees' => self::third(Money::normalize((string) $parts)),
            'expense_by_category' => array_map(fn ($r) => ['name' => $r['name'], 'amount' => self::third($r['amount'])],
                array_slice($this->breakdown->for($user, 'expense', 'category', $from, $to), 0, 10)),
            'cash' => Money::add($worth['groups']['bank']['total'], $worth['groups']['cash']['total']),
            'assets' => $worth['assets'], 'liabilities' => $worth['liabilities'], 'net_worth' => $worth['net_worth'],
            'emis' => $emis->map(fn ($e) => ['reference' => $e->reference, 'name' => $e->name, 'card' => $e->source === 'card_emi',
                'rate' => (string) $e->interest_rate_annual, 'emi' => Money::normalize((string) $e->emi_amount),
                'outstanding' => Money::normalize((string) $e->outstanding_principal), 'installments_left' => (int) ($left[$e->id] ?? 0)])->values()->all(),
            'goals' => DB::table('goals')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'active')->orderBy('name')
                ->get(['id', 'reference', 'name', 'target_amount', 'saved_amount'])->map(fn ($g) => ['reference' => $g->reference, 'name' => $g->name,
                    'target' => Money::normalize((string) $g->target_amount), 'saved' => Money::normalize((string) $g->saved_amount),
                    'monthly' => self::third(Money::normalize((string) ($goalSaved[$g->id] ?? '0')))])->values()->all(),
        ];
    }

    /**
     * Validate assumptions against the baseline: percentages −100 to 1,000 with one decimal, signed amounts,
     * a horizon of up to 60 months, a prepayment on one of the baseline's EMI plans, extra money for one goal.
     *
     * @return array<string, mixed>
     */
    public static function assumptions(array $input, array $baseline): array
    {
        $pct = function (string $key) use ($input): string {
            $v = trim((string) ($input[$key] ?? '0'));
            if ($v === '') {
                return '0.0';
            }
            if (! preg_match('/^-?\d{1,4}(\.\d)?$/', $v) || (float) $v < -100 || (float) $v > 1000) {
                throw new FinanceRuleViolation('Enter a percentage between −100 and 1,000, with at most one decimal.', $key);
            }

            return number_format((float) $v, 1, '.', '');
        };
        $amount = function (string $key, bool $signed) use ($input): string {
            $v = str_replace([',', '₹', ' '], '', trim((string) ($input[$key] ?? '')));
            if ($v === '') {
                return '0.00';
            }
            if (! preg_match($signed ? '/^-?\d{1,13}(\.\d{1,2})?$/' : '/^\d{1,13}(\.\d{1,2})?$/', $v)) {
                throw new FinanceRuleViolation($signed ? 'Enter an amount (use a minus sign for less), with at most two decimals.' : 'Enter an amount with at most two decimals.', $key);
            }

            return Money::normalize($v);
        };
        $months = (int) ($input['months'] ?? 24);
        if ($months < 1 || $months > 60) {
            throw new FinanceRuleViolation('Choose a period of 1 to 60 months.', 'months');
        }
        $out = [
            'months' => $months,
            'income_pct' => $pct('income_pct'), 'expense_pct' => $pct('expense_pct'),
            'income_extra' => $amount('income_extra', true), 'expense_extra' => $amount('expense_extra', true),
            'prepay_emi' => null, 'prepay_amount' => '0.00', 'prepay_month' => 1, 'prepay_mode' => 'keep_emi',
            'goal' => null, 'goal_extra' => '0.00',
        ];
        $emi = trim((string) ($input['prepay_emi'] ?? ''));
        if ($emi !== '') {
            if (! in_array($emi, array_column($baseline['emis'], 'reference'), true)) {
                throw new FinanceRuleViolation('Choose one of your active EMI plans.', 'prepay_emi');
            }
            $out['prepay_emi'] = $emi;
            $out['prepay_amount'] = $amount('prepay_amount', false);
            $out['prepay_month'] = max(1, min($months, (int) ($input['prepay_month'] ?? 1)));
            $out['prepay_mode'] = array_key_exists((string) ($input['prepay_mode'] ?? ''), self::MODES) ? (string) $input['prepay_mode'] : 'keep_emi';
        }
        $goal = trim((string) ($input['goal'] ?? ''));
        if ($goal !== '') {
            if (! in_array($goal, array_column($baseline['goals'], 'reference'), true)) {
                throw new FinanceRuleViolation('Choose one of your active goals.', 'goal');
            }
            $out['goal'] = $goal;
            $out['goal_extra'] = $amount('goal_extra', false);
        }

        return $out;
    }

    /** No changes: the path the current averages lead to. */
    public static function neutral(int $months): array
    {
        return ['months' => $months, 'income_pct' => '0.0', 'expense_pct' => '0.0', 'income_extra' => '0.00', 'expense_extra' => '0.00',
            'prepay_emi' => null, 'prepay_amount' => '0.00', 'prepay_month' => 1, 'prepay_mode' => 'keep_emi', 'goal' => null, 'goal_extra' => '0.00'];
    }

    /** Project the baseline month by month under the assumptions. Pure: same inputs, same results. @return array<string, mixed> */
    public static function project(array $baseline, array $assume): array
    {
        $months = (int) $assume['months'];
        // base × (1 + pct ÷ 100), exactly, rounded half up to the paisa (pct has one decimal: "12.5" → 125 tenths).
        $scale = fn (string $base, string $pct) => (string) BigDecimal::of($base)->multipliedBy(1000 + (int) str_replace('.', '', $pct))->dividedBy(1000, 2, RoundingMode::HalfUp);
        $income = Money::add($scale($baseline['income'], $assume['income_pct']), $assume['income_extra']);
        $otherExpense = Money::subtract($baseline['expense'], $baseline['interest_and_fees']);
        $expense = Money::add($scale($otherExpense, $assume['expense_pct']), $assume['expense_extra']);

        // Each EMI plan's payments month by month, regenerated after a prepayment.
        $plans = [];
        foreach ($baseline['emis'] as $plan) {
            $rows = self::rows($plan['outstanding'], $plan['rate'], $plan['emi']);
            $prepay = '0.00';
            if ($assume['prepay_emi'] === $plan['reference'] && Money::compare($assume['prepay_amount'], '0') > 0) {
                $at = (int) $assume['prepay_month'];
                $before = array_slice($rows, 0, $at);
                $left = Money::subtract($plan['outstanding'], array_reduce($before, fn ($s, $r) => Money::add($s, $r['principal']), '0.00'));
                $prepay = Money::compare($assume['prepay_amount'], $left) > 0 ? $left : Money::normalize($assume['prepay_amount']);
                $after = Money::subtract($left, $prepay);
                $tail = [];
                if (Money::compare($after, '0') > 0) {
                    $remaining = max(1, ($plan['installments_left'] ?: count($rows)) - $at);
                    $tail = $assume['prepay_mode'] === 'keep_tenure'
                        ? Amortization::forTenure($after, $plan['rate'], $remaining)['rows']
                        : self::rows($after, $plan['rate'], $plan['emi']);
                }
                $rows = array_merge($before, $tail);
            }
            $plans[] = ['plan' => $plan, 'rows' => $rows, 'prepay' => $prepay];
        }

        $goals = [];
        foreach ($baseline['goals'] as $g) {
            $goals[] = ['goal' => $g, 'monthly' => Money::add($g['monthly'], $assume['goal'] === $g['reference'] ? $assume['goal_extra'] : '0.00'), 'saved' => $g['saved'], 'done' => Money::compare($g['saved'], $g['target']) >= 0 ? 0 : null];
        }

        $cash = $baseline['cash'];
        $netWorth = $baseline['net_worth'];
        $liabilities = $baseline['liabilities'];
        $start = (new DateTimeImmutable($baseline['taken_on']))->modify('first day of next month');
        $rowsOut = [];
        $closures = [];
        $totals = ['savings' => '0.00', 'interest' => '0.00', 'emi' => '0.00', 'prepaid' => '0.00'];
        for ($m = 1; $m <= $months; $m++) {
            $interest = '0.00';
            $paid = '0.00';
            $principal = '0.00';
            $prepaid = '0.00';
            foreach ($plans as $i => $p) {
                $row = $p['rows'][$m - 1] ?? null;
                if ($row) {
                    $interest = Money::add($interest, $row['interest']);
                    $principal = Money::add($principal, $row['principal']);
                    $paid = Money::add($paid, $row['amount']);
                    if ($m === count($p['rows'])) {
                        $closures[$p['plan']['reference']] = $m;
                    }
                }
                if ($assume['prepay_emi'] === $p['plan']['reference'] && $m === (int) $assume['prepay_month'] && Money::compare($p['prepay'], '0') > 0) {
                    $prepaid = Money::add($prepaid, $p['prepay']);
                    if ($m >= count($p['rows'])) {
                        $closures[$p['plan']['reference']] = $m;
                    }
                }
            }
            $savings = Money::subtract(Money::subtract($income, $expense), $interest);
            $cash = Money::subtract(Money::subtract(Money::add($cash, Money::subtract($income, $expense)), $paid), $prepaid);
            $liabilities = Money::subtract(Money::subtract($liabilities, $principal), $prepaid);
            $netWorth = Money::add($netWorth, $savings);
            foreach ($goals as $gi => $g) {
                $goals[$gi]['saved'] = Money::add($g['saved'], $g['monthly']);
                if ($goals[$gi]['done'] === null && Money::compare($goals[$gi]['saved'], $g['goal']['target']) >= 0) {
                    $goals[$gi]['done'] = $m;
                }
            }
            $totals['savings'] = Money::add($totals['savings'], $savings);
            $totals['interest'] = Money::add($totals['interest'], $interest);
            $totals['emi'] = Money::add($totals['emi'], $paid);
            $totals['prepaid'] = Money::add($totals['prepaid'], $prepaid);
            $rowsOut[] = ['month' => $m, 'label' => $start->modify('+'.($m - 1).' months')->format('M Y'), 'income' => $income, 'expense' => $expense,
                'interest' => $interest, 'emi_paid' => $paid, 'prepaid' => $prepaid, 'savings' => $savings, 'cash' => $cash, 'liabilities' => $liabilities, 'net_worth' => $netWorth];
        }
        $label = fn (?int $m) => $m === null ? null : ($m === 0 ? 'Already reached' : $start->modify('+'.($m - 1).' months')->format('M Y'));

        return [
            'months' => $rowsOut,
            'monthly' => ['income' => $income, 'expense' => $expense],
            'totals' => $totals,
            'final' => ['cash' => $cash, 'liabilities' => $liabilities, 'net_worth' => $netWorth],
            'emis' => array_map(fn ($p) => ['reference' => $p['plan']['reference'], 'name' => $p['plan']['name'], 'closes' => $label($closures[$p['plan']['reference']] ?? null),
                'closes_month' => $closures[$p['plan']['reference']] ?? null, 'installments' => count($p['rows'])], $plans),
            'goals' => array_map(fn ($g) => ['reference' => $g['goal']['reference'], 'name' => $g['goal']['name'], 'target' => $g['goal']['target'], 'saved' => $g['saved'],
                'reached' => $label($g['done']), 'reached_month' => $g['done']], $goals),
        ];
    }

    /** Chart.js config: projected net worth and cash, current path against the scenario. */
    public static function chart(array $results): array
    {
        $points = fn (string $path, string $key) => array_map(fn ($r) => (float) $r[$key], $results[$path]['months']);

        return ['type' => 'line', 'data' => ['labels' => array_column($results['scenario']['months'], 'label'), 'datasets' => [
            ['label' => 'Net worth — this scenario', 'data' => $points('scenario', 'net_worth'), 'tension' => 0.2, 'pointRadius' => 0],
            ['label' => 'Net worth — current path', 'data' => $points('current', 'net_worth'), 'tension' => 0.2, 'pointRadius' => 0, 'borderDash' => [6, 4]],
            ['label' => 'Cash — this scenario', 'data' => $points('scenario', 'cash'), 'tension' => 0.2, 'pointRadius' => 0],
        ]]];
    }

    /** @return list<array{principal: string, interest: string, amount: string}> */
    private static function rows(string $outstanding, string $rate, string $emi): array
    {
        try {
            return Amortization::schedule($outstanding, $rate, $emi, 600);
        } catch (InvalidArgumentException) {
            return []; // an EMI that does not cover the interest cannot be projected; the plan is shown without a schedule
        }
    }

    /** A three-month total as a monthly average, half up to the paisa. */
    private static function third(string $total): string
    {
        $p = Money::paise($total);

        return Money::fromPaise(intdiv(abs($p) * 2 + 3, 6) * ($p < 0 ? -1 : 1));
    }
}
