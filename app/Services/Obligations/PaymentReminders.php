<?php

namespace App\Services\Obligations;

use App\Models\User;
use App\Notifications\Obligations\PaymentReminderEmail;
use App\Services\Planning\DashboardNotifier;
use App\View\Display;
use Illuminate\Support\Facades\DB;

/**
 * Payment reminders for Phase 9 (MRD Part 14; R-2), until the full Reminder System arrives (Phase 13):
 *
 * - "due soon": once, when a subscription charge, an EMI installment, a loan due date or a recurring occurrence
 *   is within the reminder lead time (user setting, else the system default)
 * - "overdue": when the date has passed and it is still not settled, repeated every overdue-repeat days
 * - recurring transactions: one "waiting for you" reminder per occurrence
 *
 * Each reminder is a dashboard notification plus an email (payment reminders are always sent). A key in the
 * notification data makes every reminder go out once, however often the job runs. Reminders never record,
 * confirm or pay anything.
 */
final class PaymentReminders
{
    public const TYPE = 'payment_reminder';

    public function __construct(private readonly DashboardNotifier $notifier) {}

    public function send(User $user, ?string $today = null): int
    {
        $userId = (string) $user->getKey();
        $today ??= Clock::today($userId);
        $timing = Clock::reminderTiming($userId);
        $horizon = Clock::addDays($today, $timing['lead']);
        $sent = 0;

        $charges = DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')
            ->where('c.user_id', $userId)->whereNull('c.deleted_at')->whereNull('s.deleted_at')->whereIn('c.status', SubscriptionLedger::OPEN)
            ->where('c.period_start', '<=', $horizon)->get(['c.id', 'c.period_start', 's.name', 's.reference']);
        foreach ($charges as $c) {
            $sent += $this->remind($user, 'subscription', (string) $c->id, (string) $c->period_start, $today, $timing['repeat'],
                $c->name, 'renews', route('workspace.subscriptions.show', $c->reference));
        }

        $installments = DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')
            ->where('i.user_id', $userId)->whereNull('i.deleted_at')->whereNull('e.deleted_at')->where('e.status', 'active')
            ->whereIn('i.status', ['upcoming', 'due', 'overdue', 'partially_paid'])->where('i.due_date', '<=', $horizon)
            ->get(['i.id', 'i.due_date', 'i.installment_no', 'e.name', 'e.reference']);
        foreach ($installments as $i) {
            $sent += $this->remind($user, 'emi', (string) $i->id, (string) $i->due_date, $today, $timing['repeat'],
                $i->name.' installment '.$i->installment_no, 'is due', route('workspace.emi.show', $i->reference));
        }

        $loans = DB::table('loans as l')->join('contacts as c', 'c.id', '=', 'l.contact_id')
            ->where('l.user_id', $userId)->whereNull('l.deleted_at')->whereIn('l.status', ['open', 'partially_settled'])
            ->whereNotNull('l.due_date')->where('l.due_date', '<=', $horizon)->get(['l.id', 'l.due_date', 'l.direction', 'l.reference', 'c.name']);
        foreach ($loans as $l) {
            $what = $l->direction === 'lent' ? 'Money lent to '.$l->name : 'Money borrowed from '.$l->name;
            $sent += $this->remind($user, 'loan', (string) $l->id, (string) $l->due_date, $today, $timing['repeat'],
                $what, 'is due back', route('workspace.loans.show', $l->reference));
        }

        $occurrences = DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')
            ->where('o.user_id', $userId)->whereNull('o.deleted_at')->whereNull('r.deleted_at')->where('o.status', 'pending_confirmation')
            ->where('o.due_date', '<=', $today)->get(['o.id', 'o.due_date', 'r.name', 'r.reference']);
        foreach ($occurrences as $o) {
            $key = 'recurring:'.$o->id;
            if ($this->notifier->exists($user, self::TYPE, ['key' => $key])) {
                continue;
            }
            $this->deliver($user, $key, 'recurring_pending', $o->name.' is waiting for you',
                $o->name.' was due on '.Display::calendarDate((string) $o->due_date).'. Confirm it to record the transaction, or skip it.',
                route('workspace.recurring.show', $o->reference));
            $sent++;
        }

        return $sent;
    }

    /** One "due soon" reminder, then an "overdue" reminder every $repeat days while it stays unsettled. */
    private function remind(User $user, string $kind, string $id, string $date, string $today, int $repeat, string $what, string $verb, string $url): int
    {
        if ($date >= $today) {
            $key = $kind.':'.$id.':due';
            $title = $what.' '.$verb.' '.($date === $today ? 'today' : 'on '.Display::calendarDate($date));
            $message = $title.'. Record the payment in the app when it happens.';
            $type = $kind.'_due';
        } else {
            $late = Clock::daysBetween($date, $today);
            $key = $kind.':'.$id.':overdue:'.intdiv($late - 1, $repeat);
            $title = $what.' is overdue';
            $message = $what.' was due on '.Display::calendarDate($date).' ('.$late.' '.($late === 1 ? 'day' : 'days').' ago) and is not settled yet.';
            $type = $kind.'_overdue';
        }
        if ($this->notifier->exists($user, self::TYPE, ['key' => $key])) {
            return 0;
        }
        $this->deliver($user, $key, $type, $title, $message, $url);

        return 1;
    }

    private function deliver(User $user, string $key, string $kind, string $title, string $message, string $url): void
    {
        $this->notifier->notify($user, self::TYPE, ['key' => $key, 'kind' => $kind, 'title' => $title, 'message' => $message, 'url' => $url]);
        $user->notify(new PaymentReminderEmail($kind, $title, $message, $url));
    }
}
