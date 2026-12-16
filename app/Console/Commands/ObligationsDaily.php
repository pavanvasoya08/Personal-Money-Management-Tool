<?php

namespace App\Console\Commands;

use App\Models\Emi;
use App\Models\RecurringRule;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Authorization\PermissionService;
use App\Services\Obligations\Clock;
use App\Services\Obligations\EmiLedger;
use App\Services\Obligations\RecurringManager;
use App\Services\Obligations\SubscriptionLedger;
use App\Services\Obligations\SubscriptionManager;
use App\Services\Reminders\ReminderEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Scheduled Phase 9 work, per account and in each account's own timezone:
 * open the subscription charges that are due, produce the recurring occurrences that are due, move charges and
 * EMI installments to due / overdue, then run the Reminder System (Phase 13: sync the reminders with their payment
 * items and send today's stage; accounts without reminders.view get none).
 *
 * It never creates a transaction, never marks anything paid and never moves a balance. Safe to run any number
 * of times (hourly in the scheduler): every step is idempotent and protected by unique indexes and row locks.
 * One account's failure is logged without its details and does not stop the others. Prints counts only.
 */
class ObligationsDaily extends Command
{
    protected $signature = 'pmm:obligations-daily';

    protected $description = 'Open due subscription charges and recurring occurrences, update due and overdue states, send payment reminders (never records a transaction)';

    public function handle(SubscriptionManager $subscriptions, RecurringManager $recurring, ReminderEngine $reminders, PermissionService $permissions): int
    {
        $counts = ['charges' => 0, 'occurrences' => 0, 'reminders' => 0, 'failed' => 0];
        $userIds = collect(['subscriptions', 'recurring_rules', 'emis', 'loans', 'cards', 'reminders'])
            ->flatMap(fn ($table) => DB::table($table)->whereNull('deleted_at')->distinct()->pluck('user_id'))->unique();

        foreach ($userIds as $id) {
            $user = User::query()->where('status', 'active')->find($id);
            if ($user === null) {
                continue;
            }
            try {
                $today = Clock::today((string) $id);
                foreach (Subscription::query()->ownedBy($user)->where('status', 'active')->get() as $subscription) {
                    $counts['charges'] += (int) DB::transaction(fn () => $subscriptions->openDue($subscription, $today));
                }
                DB::transaction(function () use ($user, $today): void {
                    $stale = DB::table('subscription_charges')->where('user_id', $user->getKey())->whereNull('deleted_at')
                        ->where('status', 'due')->where('period_start', '<', $today)->pluck('id');
                    foreach ($stale as $chargeId) {
                        SubscriptionLedger::refreshCharge((string) $chargeId);
                    }
                    foreach (Emi::query()->ownedBy($user)->where('status', 'active')->pluck('id') as $emiId) {
                        EmiLedger::refresh((string) $emiId);
                    }
                });
                foreach (RecurringRule::query()->ownedBy($user)->where('status', 'active')->whereNotNull('next_due_date')->get() as $rule) {
                    $counts['occurrences'] += $recurring->generate($rule, $today);
                }
                if ($permissions->allows($user, 'reminders.view')) {
                    $counts['reminders'] += $reminders->run($user, $today);
                }
            } catch (Throwable $e) {
                $counts['failed']++;
                report($e);
            }
        }
        $this->info("Charges opened: {$counts['charges']}. Occurrences added: {$counts['occurrences']}. Reminders sent: {$counts['reminders']}. Accounts with errors: {$counts['failed']}.");

        return $counts['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
