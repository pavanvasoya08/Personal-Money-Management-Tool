<?php

namespace App\Services\Reminders;

use App\Models\Reminder;
use App\Models\User;
use App\Notifications\Obligations\PaymentReminderEmail;
use App\Services\Obligations\Clock;
use App\Services\Obligations\SubscriptionLedger;
use App\Services\Planning\DashboardNotifier;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use App\View\Display;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The Reminder System (MRD Part 14; A1-07, I-8, D-14, R-2; FCR "Payment reminder escalation"). One engine for
 * every reminder; it replaces the Phase 9 interim PaymentReminders.
 *
 * sync(): keeps one reminder row per payment item, created automatically when the item is within 60 days:
 * EMI installments, subscription charges, lending and borrowing due dates, credit card due dates (from the card's
 * payment due day while it has an outstanding amount) and recurring occurrences waiting for confirmation. Custom
 * reminders are created by the user. A reminder stops by itself (completed) when the item is settled: remaining
 * amount ₹0.00, the occurrence confirmed, or for a card a transfer to it on or after the cycle's statement day.
 * It is cancelled when the item is skipped, waived, closed or moved to the Recycle Bin, or when the user stops it.
 *
 * dispatch(): stages per the FCR table, in the user's timezone: Upcoming (due date − lead days, once), Due today
 * (once), Overdue (the day after, then every overdue-repeat days until stopped). A recurring occurrence gets one
 * reminder on its date (R-2). Each message goes to Dashboard Notifications and by email; reminder_dispatches allows
 * at most one per reminder, stage, channel and day (unique index), so running the job again sends nothing twice.
 * Timing is resolved at every run: reminder → user setting → system default (D-14).
 *
 * Reminders never record, confirm or pay anything.
 */
final class ReminderEngine
{
    public const TYPE = 'payment_reminder';

    public const ACTIVE = ['scheduled', 'due', 'overdue'];

    public const STATUSES = ['scheduled' => 'Scheduled', 'due' => 'Due', 'overdue' => 'Overdue', 'completed' => 'Done', 'cancelled' => 'Stopped'];

    public const SOURCES = ['emi_installment_id' => 'emi', 'subscription_charge_id' => 'subscription', 'loan_id' => 'loan', 'card_id' => 'card', 'recurring_occurrence_id' => 'recurring'];

    public const KINDS = ['emi' => 'EMI installment', 'subscription' => 'Subscription', 'loan' => 'Lending or borrowing', 'card' => 'Credit card bill', 'recurring' => 'Recurring transaction', 'custom' => 'Custom'];

    /** Payment items are picked up this many days before they are due (the largest lead time allowed). */
    public const HORIZON_DAYS = 60;

    public function __construct(private readonly DashboardNotifier $notifier, private readonly ReferenceAllocator $references) {}

    /** Sync, then send what is due today. Returns the number of messages sent (dashboard and email count once each). */
    public function run(User $user, ?string $today = null): int
    {
        $today ??= Clock::today((string) $user->getKey());
        DB::transaction(fn () => $this->sync($user, $today));
        $sent = 0;
        foreach (Reminder::query()->ownedBy($user)->whereIn('status', self::ACTIVE)->orderBy('due_date')->orderBy('id')->pluck('id') as $id) {
            $sent += (int) DB::transaction(function () use ($user, $id, $today): int {
                $reminder = Reminder::query()->ownedBy($user)->whereKey($id)->lockForUpdate()->first();

                return $reminder && in_array($reminder->status, self::ACTIVE, true) ? $this->dispatch($user, $reminder, $today) : 0;
            });
        }

        return $sent;
    }

    /** The kind of a reminder: its source, or custom. */
    public static function kind(object $reminder): string
    {
        foreach (self::SOURCES as $column => $kind) {
            if (($reminder->{$column} ?? null) !== null) {
                return $kind;
            }
        }

        return 'custom';
    }

    public function sync(User $user, string $today): void
    {
        $userId = (string) $user->getKey();
        $horizon = Clock::addDays($today, self::HORIZON_DAYS);
        $known = fn (string $column) => DB::table('reminders')->where('user_id', $userId)->whereNotNull($column)->pluck($column)->flip();

        $have = $known('emi_installment_id');
        foreach (DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')
            ->where('i.user_id', $userId)->whereNull('i.deleted_at')->whereNull('e.deleted_at')->where('e.status', 'active')
            ->whereIn('i.status', ['upcoming', 'due', 'overdue', 'partially_paid'])->where('i.due_date', '<=', $horizon)
            ->get(['i.id', 'i.due_date', 'i.installment_no', 'i.amount_due', 'i.amount_paid', 'e.name']) as $i) {
            if (! $have->has($i->id)) {
                $this->createFor($user, ['emi_installment_id' => $i->id], $i->name.' installment '.$i->installment_no,
                    Money::subtract((string) $i->amount_due, (string) $i->amount_paid), (string) $i->due_date);
            }
        }

        $have = $known('subscription_charge_id');
        foreach (DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')
            ->where('c.user_id', $userId)->whereNull('c.deleted_at')->whereNull('s.deleted_at')->whereIn('c.status', SubscriptionLedger::OPEN)
            ->where('c.period_start', '<=', $horizon)->get(['c.id', 'c.period_start', 'c.amount_due', 'c.amount_paid', 's.name']) as $c) {
            if (! $have->has($c->id)) {
                $this->createFor($user, ['subscription_charge_id' => $c->id], $c->name.' renewal',
                    Money::subtract((string) $c->amount_due, (string) $c->amount_paid), (string) $c->period_start);
            }
        }

        $have = $known('loan_id');
        foreach (DB::table('loans as l')->join('contacts as c', 'c.id', '=', 'l.contact_id')
            ->where('l.user_id', $userId)->whereNull('l.deleted_at')->whereIn('l.status', ['open', 'partially_settled'])
            ->whereNotNull('l.due_date')->where('l.due_date', '<=', $horizon)
            ->get(['l.id', 'l.due_date', 'l.direction', 'l.outstanding_amount', 'c.name']) as $l) {
            if (! $have->has($l->id)) {
                $this->createFor($user, ['loan_id' => $l->id], self::loanTitle((string) $l->direction, (string) $l->name),
                    $l->outstanding_amount === null ? null : (string) $l->outstanding_amount, (string) $l->due_date);
            }
        }

        $have = $known('recurring_occurrence_id');
        foreach (DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')
            ->where('o.user_id', $userId)->whereNull('o.deleted_at')->whereNull('r.deleted_at')->where('o.status', 'pending_confirmation')
            ->where('o.due_date', '<=', $horizon)->get(['o.id', 'o.due_date', 'r.name', 'r.amount']) as $o) {
            if (! $have->has($o->id)) {
                $this->createFor($user, ['recurring_occurrence_id' => $o->id], (string) $o->name, (string) $o->amount, (string) $o->due_date);
            }
        }

        // Credit card bills: one reminder per due date, while the card has an outstanding amount.
        foreach (DB::table('cards')->where('user_id', $userId)->whereNull('deleted_at')->where('card_type', 'credit')->where('status', 'active')
            ->whereNotNull('payment_due_day')->where('current_outstanding', '>', 0)->get(['id', 'name', 'payment_due_day']) as $card) {
            $due = self::nextDueDate($today, (int) $card->payment_due_day);
            if (! DB::table('reminders')->where('user_id', $userId)->where('card_id', $card->id)->where('due_date', $due)->exists()) {
                $this->createFor($user, ['card_id' => $card->id], $card->name.' bill', null, $due);
            }
        }

        foreach (Reminder::query()->ownedBy($user)->whereIn('status', self::ACTIVE)->get() as $reminder) {
            $this->refresh($reminder, $today);
        }
    }

    /** Bring one active reminder up to date with its source, then set its status and next send time. */
    public function refresh(Reminder $reminder, string $today): void
    {
        $userId = (string) $reminder->user_id;
        $outcome = match (self::kind($reminder)) {
            'emi' => $this->emiState($reminder),
            'subscription' => $this->chargeState($reminder),
            'loan' => $this->loanState($reminder),
            'card' => $this->cardState($reminder),
            'recurring' => $this->occurrenceState($reminder),
            default => null,
        };
        if ($outcome === 'completed' || $outcome === 'cancelled') {
            $reminder->status = $outcome;
            $reminder->completed_at = $outcome === 'completed' ? now('UTC') : null;
            $reminder->next_send_at = null;
            $reminder->save();

            return;
        }
        $timing = Clock::reminderTiming($userId, $reminder->lead_days, $reminder->overdue_repeat_days);
        $due = $reminder->due_date->format('Y-m-d');
        $reminder->status = match (true) {
            $today > $due && self::kind($reminder) !== 'recurring' => 'overdue',
            $today >= Clock::addDays($due, -$timing['lead']) => 'due',
            default => 'scheduled',
        };
        $next = $this->nextSendDate($reminder, $today, $timing);
        $reminder->next_send_at = $next === null ? null : Clock::toUtc($next.' 00:00', $userId);
        if ($reminder->isDirty()) {
            $reminder->save();
        }
    }

    /** Send today's stage, if any. */
    public function dispatch(User $user, Reminder $reminder, string $today): int
    {
        $this->refresh($reminder, $today);
        if (! in_array($reminder->status, self::ACTIVE, true)) {
            return 0;
        }
        $timing = Clock::reminderTiming((string) $user->getKey(), $reminder->lead_days, $reminder->overdue_repeat_days);
        $stage = $this->stageToday($reminder, $today, $timing);
        if ($stage === null) {
            return 0;
        }
        $kind = self::kind($reminder);
        $due = $reminder->due_date->format('Y-m-d');
        [$title, $message] = $this->wording($reminder, $kind, $stage, $due, $today);
        $notificationKind = match (true) {
            $kind === 'recurring' => 'recurring_pending',
            default => ($kind === 'custom' ? 'reminder' : $kind).($stage === 'overdue' ? '_overdue' : '_due'),
        };
        $url = $this->url($reminder, $kind);
        $sent = 0;
        foreach (['dashboard', 'email'] as $channel) {
            $inserted = DB::table('reminder_dispatches')->insertOrIgnore([
                'id' => (string) Str::ulid(), 'user_id' => $user->getKey(), 'reminder_id' => $reminder->getKey(), 'stage' => $stage,
                'channel' => $channel, 'sent_on' => $today, 'sent_at' => now('UTC'), 'result' => 'sent', 'created_at' => now('UTC'),
            ]);
            if ($inserted === 0) {
                continue;
            }
            if ($channel === 'dashboard') {
                $this->notifier->notify($user, self::TYPE, ['key' => 'reminder:'.$reminder->getKey().':'.$stage.':'.$today, 'reminder' => (string) $reminder->getKey(),
                    'kind' => $notificationKind, 'title' => $title, 'message' => $message, 'url' => $url]);
            } else {
                $user->notify(new PaymentReminderEmail($notificationKind, $title, $message, $url));
            }
            $sent++;
        }
        $this->refresh($reminder, $today);

        return $sent > 0 ? 1 : 0;
    }

    /** The stage to send today, or null. @param  array{lead: int, repeat: int}  $timing */
    public function stageToday(Reminder $reminder, string $today, array $timing): ?string
    {
        $due = $reminder->due_date->format('Y-m-d');
        $sent = fn (string $stage) => DB::table('reminder_dispatches')->where('reminder_id', $reminder->getKey())->where('stage', $stage)->max('sent_on');
        if (self::kind($reminder) === 'recurring') {
            return $today >= $due && $sent('due_today') === null ? 'due_today' : null;
        }
        if ($today < $due) {
            return $today >= Clock::addDays($due, -$timing['lead']) && $timing['lead'] > 0 && $sent('upcoming') === null ? 'upcoming' : null;
        }
        if ($today === $due) {
            return $sent('due_today') === null ? 'due_today' : null;
        }
        $last = $sent('overdue');

        return $last === null || Clock::daysBetween((string) $last, $today) >= $timing['repeat'] ? 'overdue' : null;
    }

    /** @param  array{lead: int, repeat: int}  $timing */
    private function nextSendDate(Reminder $reminder, string $today, array $timing): ?string
    {
        $due = $reminder->due_date->format('Y-m-d');
        $sent = fn (string $stage) => DB::table('reminder_dispatches')->where('reminder_id', $reminder->getKey())->where('stage', $stage)->max('sent_on');
        if (self::kind($reminder) === 'recurring') {
            return $sent('due_today') === null ? max($due, $today) : null;
        }
        $upcoming = Clock::addDays($due, -$timing['lead']);
        if ($today < $due) {
            return $timing['lead'] > 0 && $sent('upcoming') === null ? max($upcoming, $today) : $due;
        }
        if ($today === $due && $sent('due_today') === null) {
            return $today;
        }
        $last = $sent('overdue');

        return $last === null ? max(Clock::addDays($due, 1), $today) : Clock::addDays((string) $last, $timing['repeat']);
    }

    /** @return array{0: string, 1: string} */
    private function wording(Reminder $reminder, string $kind, string $stage, string $due, string $today): array
    {
        $what = $reminder->title;
        $date = Display::calendarDate($due);
        $after = $kind === 'custom' || $kind === 'card' ? 'Mark it done in Reminders once it is settled.' : 'Record the payment in the app when it happens.';
        if ($kind === 'recurring') {
            return [$what.' is waiting for you', $what.' was due on '.$date.'. Confirm it to record the transaction, or skip it.'];
        }

        return match ($stage) {
            'upcoming' => [$what.' is due on '.$date, $what.' is due on '.$date.'. '.$after],
            'due_today' => [$what.' is due today', $what.' is due today ('.$date.'). '.$after],
            default => [$what.' is overdue', $what.' was due on '.$date.' ('.($late = Clock::daysBetween($due, $today)).' '.($late === 1 ? 'day' : 'days').' ago) and is not settled yet. '.$after],
        };
    }

    private function url(Reminder $reminder, string $kind): string
    {
        $reference = match ($kind) {
            'emi' => DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')->where('i.id', $reminder->emi_installment_id)->value('e.reference'),
            'subscription' => DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')->where('c.id', $reminder->subscription_charge_id)->value('s.reference'),
            'loan' => DB::table('loans')->where('id', $reminder->loan_id)->value('reference'),
            'card' => DB::table('cards')->where('id', $reminder->card_id)->value('reference'),
            'recurring' => DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')->where('o.id', $reminder->recurring_occurrence_id)->value('r.reference'),
            default => null,
        };
        $route = ['emi' => 'workspace.emi.show', 'subscription' => 'workspace.subscriptions.show', 'loan' => 'workspace.loans.show', 'card' => 'workspace.cards.show', 'recurring' => 'workspace.recurring.show'][$kind] ?? null;

        return $route && $reference ? route($route, $reference) : route('workspace.reminders.index');
    }

    private function emiState(Reminder $reminder): ?string
    {
        $i = DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')->where('i.id', $reminder->emi_installment_id)
            ->first(['i.status', 'i.due_date', 'i.amount_due', 'i.amount_paid', 'i.deleted_at', 'e.status as plan_status', 'e.deleted_at as plan_deleted']);

        return match (true) {
            $i === null => 'cancelled',
            $i->status === 'paid' => 'completed',
            $i->deleted_at !== null || $i->plan_deleted !== null || $i->status === 'waived' || $i->plan_status !== 'active' => 'cancelled',
            default => $this->update($reminder, (string) $i->due_date, Money::subtract((string) $i->amount_due, (string) $i->amount_paid)),
        };
    }

    private function chargeState(Reminder $reminder): ?string
    {
        $c = DB::table('subscription_charges as c')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')->where('c.id', $reminder->subscription_charge_id)
            ->first(['c.status', 'c.period_start', 'c.amount_due', 'c.amount_paid', 'c.deleted_at', 's.deleted_at as sub_deleted']);

        return match (true) {
            $c === null => 'cancelled',
            $c->status === 'paid' => 'completed',
            $c->deleted_at !== null || $c->sub_deleted !== null || ! in_array($c->status, SubscriptionLedger::OPEN, true) => 'cancelled',
            default => $this->update($reminder, (string) $c->period_start, Money::subtract((string) $c->amount_due, (string) $c->amount_paid)),
        };
    }

    private function loanState(Reminder $reminder): ?string
    {
        $l = DB::table('loans')->where('id', $reminder->loan_id)->first(['status', 'due_date', 'outstanding_amount', 'deleted_at']);

        return match (true) {
            $l === null || $l->deleted_at !== null || $l->due_date === null => 'cancelled',
            in_array($l->status, ['settled', 'written_off'], true) => 'completed',
            default => $this->update($reminder, (string) $l->due_date, $l->outstanding_amount === null ? null : (string) $l->outstanding_amount),
        };
    }

    private function occurrenceState(Reminder $reminder): ?string
    {
        $o = DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')->where('o.id', $reminder->recurring_occurrence_id)
            ->first(['o.status', 'o.due_date', 'o.deleted_at', 'r.deleted_at as rule_deleted']);

        return match (true) {
            $o === null => 'cancelled',
            $o->status === 'posted' => 'completed',
            $o->deleted_at !== null || $o->rule_deleted !== null || $o->status !== 'pending_confirmation' => 'cancelled',
            default => null,
        };
    }

    /** FCR: a card reminder stops when a transfer to the card is recorded on or after the cycle's statement day. */
    private function cardState(Reminder $reminder): ?string
    {
        $card = DB::table('cards')->where('id', $reminder->card_id)->first(['status', 'deleted_at', 'statement_day', 'payment_due_day', 'current_outstanding']);
        if ($card === null || $card->deleted_at !== null || $card->status === 'closed') {
            return 'cancelled';
        }
        if (Money::compare((string) $card->current_outstanding, '0') <= 0) {
            return 'completed';
        }
        $from = self::statementDate($reminder->due_date->format('Y-m-d'), $card->statement_day === null ? null : (int) $card->statement_day);
        $paid = DB::table('transactions')->where('user_id', $reminder->user_id)->where('destination_card_id', $reminder->card_id)
            ->where('type', 'transfer')->where('status', 'completed')->whereNull('deleted_at')
            ->where('occurred_at', '>=', Clock::toUtc($from.' 00:00', (string) $reminder->user_id))->exists();

        return $paid ? 'completed' : null;
    }

    private function update(Reminder $reminder, string $due, ?string $amount): ?string
    {
        if ($reminder->due_date->format('Y-m-d') !== $due) {
            $reminder->due_date = $due;
        }
        if ($amount !== null && ($reminder->amount_due === null || Money::compare((string) $reminder->amount_due, $amount) !== 0)) {
            $reminder->amount_due = $amount;
        }

        return null;
    }

    /** @param  array<string, string>  $source */
    private function createFor(User $user, array $source, string $title, ?string $amount, string $due): void
    {
        $reminder = Reminder::newForOwner($user, $source + ['title' => mb_substr($title, 0, 200), 'amount_due' => $amount, 'due_date' => $due, 'status' => 'scheduled']);
        $reminder->reference = $this->references->next($user, 'REM');
        $reminder->save();
    }

    public static function loanTitle(string $direction, string $contact): string
    {
        return $direction === 'lent' ? 'Money lent to '.$contact : 'Money borrowed from '.$contact;
    }

    /** The first date on or after $today that falls on $day (the month's last day for a short month). */
    public static function nextDueDate(string $today, int $day): string
    {
        $month = new DateTimeImmutable(substr($today, 0, 7).'-01');
        foreach ([0, 1] as $add) {
            $m = $month->modify('+'.$add.' month');
            $candidate = $m->format('Y-m-').sprintf('%02d', min($day, (int) $m->format('t')));
            if ($candidate >= $today) {
                return $candidate;
            }
        }

        return $candidate;
    }

    /** The statement date of the cycle that is due on $due: the last statement day before it, else the day after the previous due date. */
    public static function statementDate(string $due, ?int $statementDay): string
    {
        $month = new DateTimeImmutable(substr($due, 0, 7).'-01');
        if ($statementDay === null) {
            $previous = $month->modify('-1 month');

            return Clock::addDays($previous->format('Y-m-').sprintf('%02d', min((int) substr($due, 8, 2), (int) $previous->format('t'))), 1);
        }
        foreach ([0, -1] as $add) {
            $m = $month->modify($add.' month');
            $candidate = $m->format('Y-m-').sprintf('%02d', min($statementDay, (int) $m->format('t')));
            if ($candidate < $due) {
                return $candidate;
            }
        }

        return $candidate;
    }
}
