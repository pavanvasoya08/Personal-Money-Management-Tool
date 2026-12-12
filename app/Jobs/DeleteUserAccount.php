<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Logging\AuditLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Permanent user deletion (MRD Part 25, A1-06, Matrix "Permanently delete a user"). Runs in the background;
 * nobody sees the data it removes.
 *
 * Phase 5 scope: the account, its settings, devices, sessions, pending verifications, grants, notifications,
 * dispatch records and profile photo are removed; history rows are redacted by pmm_redact_user_history and
 * kept for their retention periods (event, user reference, time). The financial modules arrive in later
 * phases: while an account still owns any workspace record, the job stops without deleting anything and
 * records user.deletion_blocked, so no financial data is ever orphaned or exposed. Each later phase extends
 * self::WORKSPACE_TABLES' clean-up before the account row is removed.
 */
class DeleteUserAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** Owned workspace tables (Schema, class A/B/C financial and personal records) checked before deletion. */
    public const WORKSPACE_TABLES = [
        'accounts', 'bank_institutions', 'cards', 'contacts', 'categories', 'tags', 'taggables', 'transactions', 'transaction_splits',
        'loans', 'emis', 'emi_installments', 'subscriptions', 'subscription_charges', 'recurring_rules', 'recurring_occurrences',
        'obligation_payments', 'budgets', 'budget_lines', 'budget_period_results', 'goals', 'goal_contributions', 'reconciliations',
        'reconciliation_items', 'financial_snapshots', 'what_if_scenarios', 'note_categories', 'notes', 'note_links', 'attachments',
        'reminders', 'exports',
    ];

    public function __construct(public readonly string $userId, public readonly ?string $actorId) {}

    public function handle(AuditLogger $audit): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null || $user->isSuperAdmin()) {
            return;
        }
        $actor = $this->actorId ? User::query()->find($this->actorId) : null;
        $reference = $user->reference;

        $blocking = array_values(array_filter(self::WORKSPACE_TABLES, fn (string $table) => DB::table($table)->where('user_id', $user->getKey())->exists()));
        if ($blocking !== []) {
            $audit->log('user.deletion_blocked', $actor, $user, 'users', ['reason' => 'workspace_records_present', 'modules' => count($blocking)], 'user', $reference);

            return;
        }

        $photo = $user->profile_photo_path;

        DB::transaction(function () use ($user, $actor, $audit, $reference): void {
            $id = $user->getKey();

            DB::table('sessions')->where('user_id', $id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('email_otp_challenges')->where('user_id', $id)->delete();
            DB::table('email_change_requests')->where('user_id', $id)->delete();
            DB::table('mobile_change_requests')->where('user_id', $id)->delete();
            DB::table('user_devices')->where('user_id', $id)->delete();
            DB::table('user_settings')->where('user_id', $id)->delete();
            DB::table('admin_permission_grants')->where('user_id', $id)->delete();
            DB::table('notifications')->where('notifiable_type', 'user')->where('notifiable_id', $id)->delete();

            // Dispatch records are deleted with the user (U-4); the purge flag is needed for append-only tables.
            DB::statement("SET @pmm_protected_history = 'purge'");
            try {
                DB::table('notification_dispatches')->where('user_id', $id)->delete();
                DB::table('reminder_dispatches')->where('user_id', $id)->delete();
            } finally {
                DB::statement('SET @pmm_protected_history = NULL');
            }

            DB::statement('CALL pmm_redact_user_history(?)', [$id]);

            $audit->log('user.deleted', $actor, null, 'users', ['user_type' => $user->user_type->value], 'user', $reference);

            DB::table('users')->where('id', $id)->delete();
        });

        if ($photo) {
            Storage::disk('local')->delete($photo);
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('User deletion job failed.', ['user_reference' => User::query()->whereKey($this->userId)->value('reference'), 'exception' => $e::class]);
    }
}
