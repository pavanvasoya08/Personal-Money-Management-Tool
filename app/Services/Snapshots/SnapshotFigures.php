<?php

namespace App\Services\Snapshots;

use App\Models\Budget;
use App\Models\User;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Obligations\ObligationLinks;
use App\Services\Planning\BudgetFigures;
use App\Services\Planning\PeriodCalculator;
use App\Services\Reporting\Breakdown;
use App\Services\Reporting\NetWorth;
use App\Support\Money;
use App\Support\Period;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The figures of one calendar month (Financial Calculation Rules, "Financial snapshots", Contents), as at the
 * last moment of the month in the user's timezone. Used for the frozen snapshot and for the Live Data shown
 * before it exists, so both are always the same calculation. Every figure comes from the shared services
 * (PeriodTotals, Breakdown, NetWorth::at, BudgetFigures); nothing here has a rule of its own.
 *
 * - activity: income, gross expense, refunds, net expense, savings, savings rate (not shown when income is 0),
 *   expense and income by category, payment method breakdown
 * - position at month end: each account and card balance, cash, bank, card outstanding, receivables, payables,
 *   EMI outstanding principal, net worth
 * - obligations in the month: EMI paid (principal and interest), loan repayments made and received,
 *   subscription payments, overdue items at month end
 * - planning: each budget's limit, spent and remaining for its period at month end; each goal's saved amount
 *
 * Lines that name a record carry its type and id, so they can be removed when that record is permanently
 * deleted (D-20). The fingerprint hashes the month's source rows and the month-end balances.
 */
final class SnapshotFigures
{
    /** The Financial Calculation Rules version these figures follow. */
    public const RULES_VERSION = 'CR-0.4';

    public function __construct(
        private readonly PeriodTotals $totals,
        private readonly Breakdown $breakdown,
        private readonly NetWorth $netWorth,
        private readonly BudgetFigures $budgets,
        private readonly PeriodCalculator $periods,
    ) {}

    public static function month(int $year, int $month): Period
    {
        $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));

        return new Period($start->format('Y-m-d'), $start->format('Y-m-t'), $start->format('F Y'));
    }

    /** @return array{headline: array<string, string>, figures: array<string, mixed>} */
    public function build(User $user, int $year, int $month): array
    {
        $p = self::month($year, $month);
        $userId = (string) $user->getKey();
        [$from, $until] = $this->bounds($p, $userId);

        $t = $this->totals->forPeriod($user, $p->start, $p->end);
        $worth = $this->netWorth->at($user, $p->end);

        $figures = [
            'rules' => self::RULES_VERSION,
            'month' => substr($p->start, 0, 7),
            'activity' => [
                'income' => $t['income'], 'gross_expense' => $t['gross_expense'], 'refunds' => $t['refunds'], 'expense' => $t['expense'],
                'savings' => $t['net'], 'savings_rate' => Money::compare($t['income'], '0') > 0 ? Money::percentChange($t['net'], $t['income']) : null,
                'pending' => $t['pending'],
                'expense_by_category' => $this->breakdown->for($user, 'expense', 'category', $p->start, $p->end),
                'income_by_category' => $this->breakdown->for($user, 'income', 'category', $p->start, $p->end),
                'payment_methods' => $this->breakdown->for($user, 'expense', 'payment_method', $p->start, $p->end),
            ],
            'position' => [
                'assets' => $worth['assets'], 'liabilities' => $worth['liabilities'], 'net_worth' => $worth['net_worth'],
                'groups' => array_map(fn ($g) => ['label' => $g['label'], 'side' => $g['side'], 'total' => $g['total'],
                    'lines' => array_map(fn ($l) => self::line($l), $g['lines'])], $worth['groups']),
                'excluded' => array_map(fn ($l) => self::line($l), $worth['excluded']),
            ],
            'obligations' => $this->obligations($userId, $from, $until, $p, $worth),
            'planning' => ['budgets' => $this->budgetLines($user, $p), 'goals' => $this->goalLines($userId, $until)],
        ];

        return [
            'headline' => [
                'total_income' => $t['income'], 'total_expense' => $t['expense'], 'net_savings' => $t['net'],
                'total_assets' => $worth['assets'], 'total_liabilities' => $worth['liabilities'], 'net_worth' => $worth['net_worth'],
            ],
            'figures' => $figures,
        ];
    }

    /**
     * A hash of the month's source rows (financial columns of its transactions, split rows and payment links)
     * and of the month-end balances. Descriptions and notes are not part of it: they change no figure.
     */
    public function fingerprint(User $user, int $year, int $month): string
    {
        $p = self::month($year, $month);
        $userId = (string) $user->getKey();
        [$from, $until] = $this->bounds($p, $userId);

        $rows = DB::table('transactions')->where('user_id', $userId)->whereNull('deleted_at')->where('occurred_at', '>=', $from)->where('occurred_at', '<', $until)
            ->orderBy('id')->get(['id', 'type', 'status', 'amount', 'occurred_at', 'category_id', 'is_split', 'source_account_id', 'destination_account_id',
                'source_card_id', 'destination_card_id', 'refund_of_transaction_id', 'payment_method_id', 'contact_id'])->map(fn ($r) => array_values((array) $r))->all();
        $ids = array_column($rows, 0);
        $splits = $ids === [] ? [] : DB::table('transaction_splits')->whereIn('transaction_id', $ids)->orderBy('id')->get(['transaction_id', 'category_id', 'amount'])->map(fn ($r) => array_values((array) $r))->all();
        $links = $ids === [] ? [] : DB::table('obligation_payments')->whereIn('transaction_id', $ids)->whereNull('deleted_at')->orderBy('id')
            ->get(['transaction_id', 'purpose', 'amount_applied', 'principal_part', 'interest_part', 'fee_part'])->map(fn ($r) => array_values((array) $r))->all();
        $worth = $this->netWorth->at($user, $p->end);
        $balances = [];
        foreach ($worth['groups'] as $g) {
            foreach ($g['lines'] as $l) {
                $balances[] = [$l['type'], $l['id'], $l['amount']];
            }
        }
        foreach ($worth['excluded'] as $l) {
            $balances[] = [$l['type'], $l['id'], $l['amount']];
        }
        usort($balances, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return hash('sha256', json_encode([$rows, $splits, $links, $balances], JSON_THROW_ON_ERROR));
    }

    /** When the month's source rows last changed after $since (UTC), for the "source data has changed" notice. */
    public function changedAt(string $userId, int $year, int $month, string $since): ?string
    {
        [$from, $until] = $this->bounds(self::month($year, $month), $userId);
        $value = DB::table('transactions')->where('user_id', $userId)->where('occurred_at', '>=', $from)->where('occurred_at', '<', $until)
            ->selectRaw('MAX(GREATEST(updated_at, COALESCE(deleted_at, updated_at))) AS v')->value('v');

        return $value !== null && (string) $value > $since ? (string) $value : null;
    }

    /** @return array{0: string, 1: string} UTC bounds [from, until) of the month in the user's timezone */
    private function bounds(Period $p, string $userId): array
    {
        $tz = Clock::timezone($userId);

        return [UserTime::localDayStartUtc($p->start, $tz)->format('Y-m-d H:i:s'), UserTime::localDayStartUtc($p->endExclusive(), $tz)->format('Y-m-d H:i:s')];
    }

    private static function line(array $l): array
    {
        return ['type' => $l['type'], 'id' => (string) $l['id'], 'name' => $l['name'], 'reference' => $l['reference'], 'amount' => $l['amount']];
    }

    /** @return array<string, mixed> */
    private function obligations(string $userId, string $from, string $until, Period $p, array $worth): array
    {
        $inMonth = fn () => ObligationLinks::live($userId)->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $until)->whereIn('op.purpose', ObligationLinks::PAID_PURPOSES);
        $emi = $inMonth()->where(fn ($q) => $q->whereNotNull('op.emi_installment_id')->orWhereNotNull('op.emi_id'))
            ->selectRaw('COALESCE(SUM(op.principal_part), 0) AS principal, COALESCE(SUM(op.interest_part), 0) AS interest')->first();
        $loans = $inMonth()->whereNotNull('op.loan_id')->groupBy('t.type')->selectRaw('t.type, SUM(op.amount_applied) AS total')->pluck('total', 'type');

        $overdue = [];
        $paidBefore = fn (string $column) => ObligationLinks::live($userId)->where('t.occurred_at', '<', $until)->whereNotNull('op.'.$column)
            ->groupBy('op.'.$column)->selectRaw('op.'.$column.' AS id, SUM(op.principal_part + op.interest_part) AS paid, SUM(op.amount_applied) AS applied');
        $installmentsPaid = $paidBefore('emi_installment_id')->get()->keyBy('id');
        foreach (DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')->where('i.user_id', $userId)->whereNull('i.deleted_at')->whereNull('e.deleted_at')
            ->where('e.status', '<>', 'draft')->where('i.status', '<>', 'waived')->where('i.due_date', '<', $p->end)
            ->get(['i.id', 'i.installment_no', 'i.amount_due', 'e.id as emi_id', 'e.name', 'e.reference']) as $i) {
            $left = Money::subtract((string) $i->amount_due, Money::normalize((string) ($installmentsPaid[$i->id]->paid ?? '0')));
            if (Money::compare($left, '0') > 0) {
                $overdue[] = ['type' => 'emi', 'id' => $i->emi_id, 'name' => $i->name.' #'.$i->installment_no, 'reference' => $i->reference, 'amount' => $left];
            }
        }
        $chargesPaid = $paidBefore('subscription_charge_id')->get()->keyBy('id');
        foreach (DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')->where('c.user_id', $userId)->whereNull('c.deleted_at')->whereNull('s.deleted_at')
            ->where('c.status', '<>', 'skipped')->where('c.period_start', '<', $p->end)->where('c.created_at', '<', $until)
            ->get(['c.id', 'c.amount_due', 's.id as subscription_id', 's.name', 's.reference']) as $c) {
            $left = Money::subtract((string) $c->amount_due, Money::normalize((string) ($chargesPaid[$c->id]->applied ?? '0')));
            if (Money::compare($left, '0') > 0) {
                $overdue[] = ['type' => 'subscription', 'id' => $c->subscription_id, 'name' => $c->name, 'reference' => $c->reference, 'amount' => $left];
            }
        }
        $loanLeft = [];
        foreach (['receivables', 'payables'] as $group) {
            foreach ($worth['groups'][$group]['lines'] as $l) {
                $loanLeft[(string) $l['id']] = $l;
            }
        }
        foreach (DB::table('loans')->where('user_id', $userId)->whereNull('deleted_at')->whereNotNull('due_date')->where('due_date', '<', $p->end)->pluck('id') as $id) {
            if (isset($loanLeft[$id])) {
                $l = $loanLeft[$id];
                $overdue[] = ['type' => 'loan', 'id' => (string) $id, 'name' => $l['name'], 'reference' => $l['reference'], 'amount' => $l['amount']];
            }
        }

        return [
            'emi_principal_paid' => Money::normalize((string) $emi->principal),
            'emi_interest_paid' => Money::normalize((string) $emi->interest),
            'loan_repayments_made' => Money::normalize((string) ($loans['obligation_out'] ?? '0')),
            'loan_repayments_received' => Money::normalize((string) ($loans['obligation_in'] ?? '0')),
            'subscription_payments' => Money::normalize((string) ObligationLinks::live($userId)->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $until)
                ->whereNotNull('op.subscription_charge_id')->sum('op.amount_applied')),
            'overdue_count' => count($overdue),
            'overdue_amount' => array_reduce($overdue, fn ($s, $o) => Money::add($s, $o['amount']), '0.00'),
            'overdue' => $overdue,
        ];
    }

    /** Each budget's period that contains the month end (or overlaps the month), spent up to the month end. @return list<array<string, mixed>> */
    private function budgetLines(User $user, Period $month): array
    {
        $fy = $this->budgets->fyStart((string) $user->getKey());
        $out = [];
        foreach (Budget::query()->ownedBy($user)->orderBy('name')->get() as $budget) {
            $first = $this->budgets->firstPeriod($budget);
            if ($first->start > $month->end) {
                continue;
            }
            if (! $budget->repeats || $budget->period_type === 'custom') {
                if ($first->end < $month->start) {
                    continue;
                }
                $period = $first;
            } else {
                $period = $this->periods->containing($budget->period_type, $month->end, $fy);
            }
            $upTo = new Period($period->start, min($period->end, $month->end), $period->label);
            $f = $this->budgets->figures($budget, $upTo);
            $out[] = ['type' => 'budget', 'id' => (string) $budget->getKey(), 'name' => $budget->name, 'reference' => $budget->reference, 'period' => $period->label,
                'limit' => $f['limit'], 'spent' => $f['spent'], 'remaining' => $f['remaining'], 'progress' => $f['progress'], 'over' => $f['over']];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function goalLines(string $userId, string $until): array
    {
        $saved = DB::table('goal_contributions')->where('user_id', $userId)->whereNull('deleted_at')->where('occurred_at', '<', $until)->groupBy('goal_id')
            ->selectRaw("goal_id, SUM(CASE WHEN direction = 'contribution' THEN amount ELSE -amount END) AS saved")->pluck('saved', 'goal_id');

        return DB::table('goals')->where('user_id', $userId)->whereNull('deleted_at')->where('created_at', '<', $until)->orderBy('name')
            ->get(['id', 'reference', 'name', 'target_amount'])->map(function ($g) use ($saved) {
                $amount = Money::normalize((string) ($saved[$g->id] ?? '0'));

                return ['type' => 'goal', 'id' => (string) $g->id, 'name' => $g->name, 'reference' => $g->reference, 'target' => Money::normalize((string) $g->target_amount),
                    'saved' => $amount, 'progress' => Money::percentOfDecimal($amount, (string) $g->target_amount)];
            })->all();
    }
}
