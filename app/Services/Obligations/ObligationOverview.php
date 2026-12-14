<?php

namespace App\Services\Obligations;

use App\Models\RecurringRule;
use App\Models\User;
use App\Support\Money;
use App\Support\Recurrence;
use App\Support\UserTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * What is waiting and coming up across the Phase 9 modules, for the dashboard. Expected amounts are labelled as
 * expected and never added to actual totals; "actual" figures come from completed transactions only. Each part
 * appears only with its module's view permission, and only the signed-in user's own records are read.
 */
final class ObligationOverview
{
    /** @return array<string, mixed> */
    public function for(User $user, int $days = 30): array
    {
        $userId = (string) $user->getKey();
        $today = Clock::today($userId);
        $until = Clock::addDays($today, $days);
        $can = fn (string $key) => Gate::forUser($user)->allows($key);
        $items = [];
        $waiting = ['recurring' => 0, 'subscriptions' => 0, 'emi' => 0, 'overdue' => 0];

        if ($can('recurring.view')) {
            $pending = DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')
                ->where('o.user_id', $userId)->whereNull('o.deleted_at')->whereNull('r.deleted_at')->where('o.status', 'pending_confirmation')
                ->orderBy('o.due_date')->get(['o.id', 'o.due_date', 'r.name', 'r.reference', 'r.txn_type', 'r.amount']);
            $waiting['recurring'] = $pending->count();
            foreach ($pending as $o) {
                $items[] = $this->item((string) $o->due_date, $today, $o->name, (string) $o->amount, $o->txn_type === 'income' ? 'Income to confirm' : ($o->txn_type === 'transfer' ? 'Transfer to confirm' : 'Expense to confirm'),
                    route('workspace.recurring.confirm-form', [$o->reference, $o->id]), 'icon-repeat', true);
            }
            foreach (RecurringRule::query()->ownedBy($user)->where('status', 'active')->whereNotNull('next_due_date')->where('next_due_date', '<=', $until)->get() as $rule) {
                $end = $rule->end_date && $rule->end_date->format('Y-m-d') < $until ? $rule->end_date->format('Y-m-d') : $until;
                foreach (Recurrence::between($rule->start_date->format('Y-m-d'), $rule->frequency, (int) $rule->interval, $rule->next_due_date->format('Y-m-d'), $end, 5) as $date) {
                    $items[] = $this->item($date, $today, $rule->name, (string) $rule->amount, 'Expected '.$rule->txn_type, route('workspace.recurring.show', $rule->reference), 'icon-repeat', false);
                }
            }
        }
        if ($can('subscriptions.view')) {
            $charges = DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')
                ->where('c.user_id', $userId)->whereNull('c.deleted_at')->whereNull('s.deleted_at')->whereIn('c.status', SubscriptionLedger::OPEN)
                ->get(['c.period_start', 'c.amount_due', 'c.amount_paid', 's.name', 's.reference']);
            $waiting['subscriptions'] = $charges->count();
            foreach ($charges as $c) {
                $items[] = $this->item((string) $c->period_start, $today, $c->name, Money::subtract((string) $c->amount_due, (string) $c->amount_paid), 'Subscription to pay', route('workspace.subscriptions.show', $c->reference), 'icon-tv', true);
            }
            $upcoming = DB::table('subscriptions')->where('user_id', $userId)->whereNull('deleted_at')->where('status', 'active')
                ->where('next_renewal_date', '<=', $until)->whereNotIn('id', DB::table('subscription_charges')->where('user_id', $userId)->whereNull('deleted_at')->whereIn('status', SubscriptionLedger::OPEN)->select('subscription_id'))
                ->get(['name', 'reference', 'amount', 'next_renewal_date']);
            foreach ($upcoming as $s) {
                $items[] = $this->item((string) $s->next_renewal_date, $today, $s->name, (string) $s->amount, 'Renews', route('workspace.subscriptions.show', $s->reference), 'icon-tv', false);
            }
        }
        if ($can('emi.view')) {
            $installments = DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')
                ->where('i.user_id', $userId)->whereNull('i.deleted_at')->whereNull('e.deleted_at')->where('e.status', 'active')
                ->whereNotIn('i.status', ['paid', 'waived'])->where('i.due_date', '<=', $until)
                ->get(['i.due_date', 'i.installment_no', 'i.amount_due', 'i.amount_paid', 'i.status', 'e.name', 'e.reference']);
            foreach ($installments as $i) {
                $open = in_array($i->status, ['due', 'overdue', 'partially_paid'], true);
                $waiting['emi'] += $open ? 1 : 0;
                $items[] = $this->item((string) $i->due_date, $today, $i->name.' #'.$i->installment_no, Money::subtract((string) $i->amount_due, (string) $i->amount_paid), 'EMI installment', route('workspace.emi.show', $i->reference), 'icon-hand-coins', $open);
            }
        }
        if ($can('loans.view')) {
            $loans = DB::table('loans as l')->join('contacts as c', 'c.id', '=', 'l.contact_id')->where('l.user_id', $userId)->whereNull('l.deleted_at')
                ->whereIn('l.status', ['open', 'partially_settled'])->whereNotNull('l.due_date')->where('l.due_date', '<=', $until)
                ->get(['l.due_date', 'l.direction', 'l.outstanding_amount', 'l.reference', 'c.name']);
            foreach ($loans as $l) {
                $items[] = $this->item((string) $l->due_date, $today, ($l->direction === 'lent' ? 'From ' : 'To ').$l->name, (string) $l->outstanding_amount, $l->direction === 'lent' ? 'Loan due back' : 'Loan to repay', route('workspace.loans.show', $l->reference), 'icon-users', false);
            }
        }
        usort($items, fn ($a, $b) => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);
        foreach ($items as $item) {
            $waiting['overdue'] += $item['overdue'] ? 1 : 0;
        }

        return [
            'items' => array_slice($items, 0, 12),
            'waiting' => $waiting,
            'subscriptions_paid' => $can('subscriptions.view') ? $this->subscriptionsPaid($userId) : null,
            'recent' => $can('recurring.view') ? DB::table('transactions as t')->join('recurring_occurrences as o', 'o.id', '=', 't.recurring_occurrence_id')
                ->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')->where('t.user_id', $userId)->whereNull('t.deleted_at')->where('t.status', 'completed')
                ->orderByDesc('t.occurred_at')->limit(5)->get(['t.reference', 't.occurred_at', 't.amount', 't.type', 'r.name'])->all() : [],
        ];
    }

    /** @return array<string, mixed> */
    private function item(string $date, string $today, string $name, string $amount, string $what, string $url, string $icon, bool $actionNeeded): array
    {
        return ['date' => $date, 'name' => $name, 'amount' => $amount, 'what' => $what, 'url' => $url, 'icon' => $icon, 'action' => $actionNeeded, 'overdue' => $actionNeeded && $date < $today];
    }

    /** Actual subscription payments this calendar month (completed, non-deleted transactions). */
    private function subscriptionsPaid(string $userId): array
    {
        $tz = Clock::timezone($userId);
        $now = UserTime::toLocal(now('UTC'), $tz);
        $from = UserTime::localDayStartUtc($now->format('Y-m-01'), $tz)->format('Y-m-d H:i:s');
        $to = UserTime::localDayStartUtc($now->modify('first day of next month')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s');
        $amount = DB::table('obligation_payments as op')->join('transactions as t', 't.id', '=', 'op.transaction_id')
            ->where('op.user_id', $userId)->whereNotNull('op.subscription_charge_id')->whereNull('op.deleted_at')->whereNull('t.deleted_at')
            ->where('t.status', 'completed')->where('t.occurred_at', '>=', $from)->where('t.occurred_at', '<', $to)->sum('op.amount_applied');

        return ['amount' => Money::normalize((string) $amount), 'label' => $now->format('F Y')];
    }
}
