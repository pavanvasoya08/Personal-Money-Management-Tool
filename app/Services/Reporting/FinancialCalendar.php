<?php

namespace App\Services\Reporting;

use App\Models\RecurringRule;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Obligations\SubscriptionLedger;
use App\Support\Money;
use App\Support\Recurrence;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The financial calendar (MRD item 16): one month, day by day, in the user's timezone.
 *
 * - Transactions: completed and pending entries on the day they occurred. Day and month totals come from
 *   PeriodTotals, so they follow the same rules as every other total (pending entries never count).
 * - Dates to watch: EMI installments, subscription charges and renewals, recurring entries, loan due dates,
 *   goal target dates and credit card payment due days. Future renewals and recurring dates are projected from
 *   the schedule and marked "expected": nothing on the calendar creates or changes a transaction.
 *
 * Each kind appears only with its module's view permission, and only the signed-in user's records are read.
 */
final class FinancialCalendar
{
    /** Projected schedule dates per subscription or rule in one month (a daily rule has at most 31). */
    private const MAX_PROJECTED = 31;

    public function __construct(private readonly PeriodTotals $totals) {}

    /** The month to show: "YYYY-MM" from the request, or the user's current month. */
    public static function month(?string $value, string $userId): string
    {
        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m) && (int) $m[1] >= 1970 && (int) $m[1] <= 2100) {
            return $value;
        }

        return substr(Clock::today($userId), 0, 7);
    }

    /** @return array<string, mixed> */
    public function for(User $user, string $month): array
    {
        $userId = (string) $user->getKey();
        $tz = Clock::timezone($userId);
        $today = Clock::today($userId);
        $first = $month.'-01';
        $last = (new DateTimeImmutable($first))->format('Y-m-t');
        $can = fn (string $key) => Gate::forUser($user)->allows($key);

        $days = [];
        for ($d = new DateTimeImmutable($first); $d->format('Y-m-d') <= $last; $d = $d->modify('+1 day')) {
            $days[$d->format('Y-m-d')] = ['transactions' => [], 'events' => [], 'totals' => null];
        }

        if ($can('transactions.view')) {
            $from = UserTime::localDayStartUtc($first, $tz)->format('Y-m-d H:i:s');
            $to = UserTime::localDayStartUtc((new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');
            $entries = Transaction::query()->ownedBy($user)->whereIn('status', ['completed', 'pending'])
                ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to)->orderBy('occurred_at')->orderBy('created_at')
                ->get(['id', 'reference', 'type', 'amount', 'description', 'status', 'occurred_at', 'created_at']);
            foreach ($entries as $t) {
                $date = Clock::localDate($t->occurred_at, $userId);
                if (isset($days[$date])) {
                    $days[$date]['transactions'][] = [
                        'reference' => $t->reference, 'type' => $t->type, 'amount' => Money::normalize((string) $t->amount),
                        'title' => $t->description ?: $t->type->label(), 'status' => $t->status->value, 'time' => UserTime::toLocal($t->occurred_at, $tz)->format('h:i A'),
                    ];
                }
            }
            foreach ($days as $date => $day) {
                if (array_filter($day['transactions'], fn ($t) => $t['status'] === 'completed') !== []) {
                    $days[$date]['totals'] = $this->totals->forPeriod($user, $date, $date);
                }
            }
        }

        foreach ($this->events($user, $first, $last, $today, $can) as $event) {
            $days[$event['date']]['events'][] = $event;
        }
        foreach ($days as $date => $day) {
            usort($days[$date]['events'], fn ($a, $b) => [$a['order'], $a['title']] <=> [$b['order'], $b['title']]);
        }

        $start = new DateTimeImmutable($first);

        return [
            'month' => $month,
            'label' => $start->format('F Y'),
            'previous' => $start->modify('-1 month')->format('Y-m'),
            'next' => $start->modify('+1 month')->format('Y-m'),
            'current' => substr($today, 0, 7),
            'today' => $today,
            'days' => $days,
            'weeks' => self::weeks($first, $last),
            'totals' => $can('transactions.view') ? $this->totals->forPeriod($user, $first, $last) : null,
        ];
    }

    /**
     * Monday-first weeks covering the month; dates outside the month are null.
     *
     * @return list<list<?string>>
     */
    public static function weeks(string $first, string $last): array
    {
        $weeks = [];
        $week = array_fill(0, (int) (new DateTimeImmutable($first))->format('N') - 1, null);
        for ($d = new DateTimeImmutable($first); $d->format('Y-m-d') <= $last; $d = $d->modify('+1 day')) {
            $week[] = $d->format('Y-m-d');
            if (count($week) === 7) {
                $weeks[] = $week;
                $week = [];
            }
        }
        if ($week !== []) {
            $weeks[] = array_pad($week, 7, null);
        }

        return $weeks;
    }

    /** @return list<array<string, mixed>> */
    private function events(User $user, string $first, string $last, string $today, callable $can): array
    {
        $userId = (string) $user->getKey();
        $events = [];
        $state = fn (string $date, bool $open) => $open ? ($date < $today ? 'overdue' : 'due') : 'done';

        if ($can('emi.view')) {
            $rows = DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')
                ->where('i.user_id', $userId)->whereNull('i.deleted_at')->whereNull('e.deleted_at')->whereNotIn('e.status', ['draft'])
                ->where('i.status', '<>', 'waived')->whereBetween('i.due_date', [$first, $last])
                ->get(['i.due_date', 'i.installment_no', 'i.amount_due', 'i.amount_paid', 'i.status', 'e.name', 'e.reference']);
            foreach ($rows as $r) {
                $open = $r->status !== 'paid';
                $events[] = $this->event((string) $r->due_date, 'emi', 'icon-hand-coins', $r->name.' #'.$r->installment_no, 'EMI installment',
                    $open ? Money::subtract((string) $r->amount_due, (string) $r->amount_paid) : Money::normalize((string) $r->amount_due),
                    $state((string) $r->due_date, $open), route('workspace.emi.show', $r->reference));
            }
        }

        if ($can('subscriptions.view')) {
            $charges = DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')
                ->where('c.user_id', $userId)->whereNull('c.deleted_at')->whereNull('s.deleted_at')->whereBetween('c.period_start', [$first, $last])
                ->get(['c.period_start', 'c.amount_due', 'c.amount_paid', 'c.status', 's.id as subscription_id', 's.name', 's.reference']);
            $charged = [];
            foreach ($charges as $c) {
                $charged[$c->subscription_id.'|'.$c->period_start] = true;
                $open = in_array($c->status, SubscriptionLedger::OPEN, true);
                $events[] = $this->event((string) $c->period_start, 'subscription', 'icon-tv', $c->name, $c->status === 'skipped' ? 'Renewal skipped' : ($open ? 'Subscription to pay' : 'Subscription paid'),
                    $open ? Money::subtract((string) $c->amount_due, (string) $c->amount_paid) : Money::normalize((string) $c->amount_due),
                    $c->status === 'skipped' ? 'skipped' : $state((string) $c->period_start, $open), route('workspace.subscriptions.show', $c->reference));
            }
            $active = Subscription::query()->ownedBy($user)->where('status', 'active')->where('next_renewal_date', '<=', $last)->get();
            foreach ($active as $s) {
                $next = $s->next_renewal_date->format('Y-m-d');
                $firstCharge = DB::table('subscription_charges')->where('subscription_id', $s->id)->min('period_start');
                $every = SubscriptionLedger::every($s);
                $anchor = $firstCharge && Recurrence::isOn((string) $firstCharge, $s->billing_cycle, $every, $next) ? (string) $firstCharge : $next;
                foreach (Recurrence::between($anchor, $s->billing_cycle, $every, max($next, $first), $last, self::MAX_PROJECTED) as $date) {
                    if (! isset($charged[$s->id.'|'.$date])) {
                        $events[] = $this->event($date, 'subscription', 'icon-tv', $s->name, 'Expected renewal', Money::normalize((string) $s->amount), 'expected', route('workspace.subscriptions.show', $s->reference));
                    }
                }
            }
        }

        if ($can('recurring.view')) {
            $occurrences = DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')
                ->where('o.user_id', $userId)->whereNull('o.deleted_at')->whereNull('r.deleted_at')->whereBetween('o.due_date', [$first, $last])
                ->get(['o.id', 'o.due_date', 'o.status', 'r.name', 'r.reference', 'r.amount', 'r.txn_type']);
            foreach ($occurrences as $o) {
                [$what, $eventState, $url] = match ($o->status) {
                    'pending_confirmation' => ['To confirm', $state((string) $o->due_date, true), route('workspace.recurring.confirm-form', [$o->reference, $o->id])],
                    'skipped' => ['Skipped', 'skipped', route('workspace.recurring.show', $o->reference)],
                    default => ['Confirmed', 'done', route('workspace.recurring.show', $o->reference)],
                };
                $events[] = $this->event((string) $o->due_date, 'recurring', 'icon-repeat', $o->name, 'Recurring '.$o->txn_type.' · '.$what, Money::normalize((string) $o->amount), $eventState, $url);
            }
            foreach (RecurringRule::query()->ownedBy($user)->where('status', 'active')->whereNotNull('next_due_date')->where('next_due_date', '<=', $last)->get() as $rule) {
                $end = $rule->end_date && $rule->end_date->format('Y-m-d') < $last ? $rule->end_date->format('Y-m-d') : $last;
                $from = max($rule->next_due_date->format('Y-m-d'), $first);
                foreach (Recurrence::between($rule->start_date->format('Y-m-d'), $rule->frequency, (int) $rule->interval, $from, $end, self::MAX_PROJECTED) as $date) {
                    $events[] = $this->event($date, 'recurring', 'icon-repeat', $rule->name, 'Expected '.$rule->txn_type, Money::normalize((string) $rule->amount), 'expected', route('workspace.recurring.show', $rule->reference));
                }
            }
        }

        if ($can('loans.view')) {
            $loans = DB::table('loans as l')->join('contacts as c', 'c.id', '=', 'l.contact_id')->where('l.user_id', $userId)->whereNull('l.deleted_at')
                ->whereNotNull('l.due_date')->whereBetween('l.due_date', [$first, $last])
                ->get(['l.due_date', 'l.direction', 'l.outstanding_amount', 'l.status', 'l.reference', 'c.name']);
            foreach ($loans as $l) {
                $open = in_array($l->status, ['open', 'partially_settled'], true);
                $events[] = $this->event((string) $l->due_date, 'loan', 'icon-users', ($l->direction === 'lent' ? 'From ' : 'To ').$l->name,
                    $l->direction === 'lent' ? 'Loan due back' : 'Loan to repay', $open ? Money::normalize((string) $l->outstanding_amount) : null,
                    $state((string) $l->due_date, $open), route('workspace.loans.show', $l->reference));
            }
        }

        if ($can('goals.view')) {
            $goals = DB::table('goals')->where('user_id', $userId)->whereNull('deleted_at')->whereBetween('target_date', [$first, $last])->get(['target_date', 'name', 'reference', 'status', 'target_amount', 'saved_amount']);
            foreach ($goals as $g) {
                $events[] = $this->event((string) $g->target_date, 'goal', 'icon-target', $g->name, $g->status === 'achieved' ? 'Goal reached' : 'Goal target date',
                    $g->status === 'achieved' ? null : Money::subtract((string) $g->target_amount, (string) $g->saved_amount), $g->status === 'achieved' ? 'done' : 'expected', route('workspace.goals.show', $g->reference));
            }
        }

        // Credit card payment due days, for this month and later months only: past dues are history the
        // records do not hold (statements are not tracked). No amount: the bill amount is not tracked either.
        if ($can('cards.view') && $last >= $today) {
            $cards = DB::table('cards')->where('user_id', $userId)->whereNull('deleted_at')->where('card_type', 'credit')->where('status', 'active')
                ->whereNotNull('payment_due_day')->get(['name', 'reference', 'payment_due_day']);
            foreach ($cards as $c) {
                $date = substr($first, 0, 8).sprintf('%02d', min((int) $c->payment_due_day, (int) substr($last, 8, 2)));
                if ($date >= $today) {
                    $events[] = $this->event($date, 'card', 'icon-credit-card', $c->name, 'Card payment due day', null, 'expected', route('workspace.cards.show', $c->reference));
                }
            }
        }

        return $events;
    }

    /** @return array<string, mixed> */
    private function event(string $date, string $kind, string $icon, string $title, string $what, ?string $amount, string $state, string $url): array
    {
        $order = ['overdue' => 0, 'due' => 1, 'expected' => 2, 'done' => 3, 'skipped' => 4][$state] ?? 5;

        return compact('date', 'kind', 'icon', 'title', 'what', 'amount', 'state', 'url', 'order');
    }
}
