<?php

namespace App\Services\Reminders;

use App\Models\Reminder;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use App\Services\Obligations\Clock;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * What the user does with reminders (reminders.*). Custom reminders are created, edited, marked done, deleted to
 * the Recycle Bin, restored and deleted permanently. Payment reminders made by the engine follow their payment
 * item: the user can change their timing (D-14 individual setting), stop them and resume them, and mark a credit
 * card bill done; they are removed only together with their payment item.
 */
final class ReminderManager
{
    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly ReminderEngine $engine,
    ) {}

    public function create(User $owner, array $data): Reminder
    {
        return DB::transaction(function () use ($owner, $data): Reminder {
            $reminder = Reminder::newForOwner($owner, $this->custom($data) + $this->timing($data) + ['status' => 'scheduled']);
            $reminder->reference = $this->references->next($owner, 'REM');
            $reminder->created_by = $owner->getKey();
            $reminder->save();
            $this->engine->refresh($reminder, Clock::today((string) $owner->getKey()));
            $this->history->record($owner, 'reminders.created', 'reminders', 'Reminder added', $reminder);

            return $reminder;
        });
    }

    public function update(User $actor, Reminder $reminder, array $data): Reminder
    {
        return DB::transaction(function () use ($actor, $reminder, $data): Reminder {
            $attributes = $this->timing($data);
            if (ReminderEngine::kind($reminder) === 'custom') {
                $attributes += $this->custom($data);
            }
            $before = $reminder->only(array_keys($attributes));
            $reminder->fill($attributes);
            $changed = array_keys($reminder->getDirty());
            $reminder->updated_by = $actor->getKey();
            $reminder->save();
            if (in_array($reminder->status, ReminderEngine::ACTIVE, true)) {
                $this->engine->refresh($reminder, Clock::today((string) $actor->getKey()));
            }
            if ($changed !== [] && $before !== []) {
                $this->history->record($actor, 'reminders.updated', 'reminders', 'Reminder updated', $reminder, $changed);
            }

            return $reminder;
        });
    }

    /** Custom reminders and credit card bills are settled outside the app's payment records, so the user marks them done. */
    public function markDone(User $actor, Reminder $reminder): void
    {
        if (! in_array(ReminderEngine::kind($reminder), ['custom', 'card'], true)) {
            throw new FinanceRuleViolation('This reminder stops by itself once the payment is recorded.');
        }
        $this->setStatus($actor, $reminder, 'completed', 'Reminder marked done');
    }

    public function stop(User $actor, Reminder $reminder): void
    {
        $this->setStatus($actor, $reminder, 'cancelled', 'Reminder stopped');
    }

    public function resume(User $actor, Reminder $reminder): void
    {
        DB::transaction(function () use ($actor, $reminder): void {
            if (in_array($reminder->status, ReminderEngine::ACTIVE, true)) {
                throw new FinanceRuleViolation('This reminder is already on.');
            }
            $reminder->status = 'scheduled';
            $reminder->completed_at = null;
            $reminder->updated_by = $actor->getKey();
            $reminder->save();
            $this->engine->refresh($reminder, Clock::today((string) $actor->getKey()));
            if (! in_array($reminder->status, ReminderEngine::ACTIVE, true)) {
                throw new FinanceRuleViolation('The payment is already settled or no longer open, so there is nothing to remind you about.');
            }
            $this->history->record($actor, 'reminders.updated', 'reminders', 'Reminder resumed', $reminder, ['status']);
        });
    }

    public function delete(User $actor, Reminder $reminder): void
    {
        $this->customOnly($reminder);
        $this->lifecycle->softDelete($actor, $reminder, 'reminders', 'this reminder', '');
    }

    public function restore(User $actor, Reminder $reminder): void
    {
        $this->lifecycle->restore($actor, $reminder, 'reminders', 'this reminder');
    }

    /** Its sending history and dashboard notifications go with it (FinanceHistory → LinkedRecords). */
    public function forceDelete(User $actor, Reminder $reminder): void
    {
        $this->customOnly($reminder);
        $this->lifecycle->forceDelete($actor, $reminder, 'reminders', 'this reminder');
    }

    private function setStatus(User $actor, Reminder $reminder, string $status, string $description): void
    {
        DB::transaction(function () use ($actor, $reminder, $status, $description): void {
            if (! in_array($reminder->status, ReminderEngine::ACTIVE, true)) {
                throw new FinanceRuleViolation('This reminder is already '.strtolower(ReminderEngine::STATUSES[$reminder->status] ?? 'off').'.');
            }
            $reminder->status = $status;
            $reminder->completed_at = $status === 'completed' ? now('UTC') : null;
            $reminder->next_send_at = null;
            $reminder->updated_by = $actor->getKey();
            $reminder->save();
            $this->history->record($actor, 'reminders.updated', 'reminders', $description, $reminder, ['status']);
        });
    }

    private function customOnly(Reminder $reminder): void
    {
        if (ReminderEngine::kind($reminder) !== 'custom') {
            throw new FinanceRuleViolation('Payment reminders follow their payment: stop this one instead. It is removed when the payment item is deleted permanently.');
        }
    }

    /** @return array<string, mixed> */
    private function custom(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            throw new FinanceRuleViolation('Enter what to remind you about, up to 200 characters.', 'title');
        }
        $amount = filled($data['amount_due'] ?? null) ? Money::normalize((string) $data['amount_due']) : null;
        if ($amount !== null && Money::compare($amount, '0') <= 0) {
            throw new FinanceRuleViolation('Enter an amount above zero, or leave it empty.', 'amount_due');
        }
        $due = (string) ($data['due_date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) !== 1 || ! checkdate((int) substr($due, 5, 2), (int) substr($due, 8, 2), (int) substr($due, 0, 4))) {
            throw new FinanceRuleViolation('Choose the due date.', 'due_date');
        }

        return ['title' => $title, 'amount_due' => $amount, 'due_date' => $due];
    }

    /** NULL inherits the user's setting, then the system default (D-14). @return array<string, ?int> */
    private function timing(array $data): array
    {
        $lead = filled($data['lead_days'] ?? null) ? (int) $data['lead_days'] : null;
        $repeat = filled($data['overdue_repeat_days'] ?? null) ? (int) $data['overdue_repeat_days'] : null;
        if ($lead !== null && ($lead < 0 || $lead > 60)) {
            throw new FinanceRuleViolation('Use 0 to 60 days, or leave it empty to use your usual timing.', 'lead_days');
        }
        if ($repeat !== null && ($repeat < 1 || $repeat > 60)) {
            throw new FinanceRuleViolation('Use 1 to 60 days, or leave it empty to use your usual timing.', 'overdue_repeat_days');
        }

        return ['lead_days' => $lead, 'overdue_repeat_days' => $repeat];
    }
}
