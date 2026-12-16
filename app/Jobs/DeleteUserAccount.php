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
 * kept for their retention periods (event, user reference, time). Phase 6 and 7 records (accounts, banks,
 * cards, payees and payers, categories, transactions, split rows, reconciliations) are deleted with the account. For modules whose clean-up is
 * not built yet, while the account still owns any of their records the job stops without deleting anything
 * and records user.deletion_blocked, so no financial data is ever orphaned or exposed. Each later phase moves
 * its tables from self::WORKSPACE_TABLES to the clean-up before the account row is removed.
 */
class DeleteUserAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /**
     * Owned workspace tables of modules whose clean-up is not built yet: while the account owns a row in any of
     * them, deletion stops (Schema, class A/B/C financial and personal records). Since Phase 14 every module's
     * clean-up is built, so the list is empty; it stays as the safeguard for future modules.
     */
    public const WORKSPACE_TABLES = [];

    /**
     * Phase 6 to 9 records removed with the account, in foreign-key order (children first): reconciliations
     * (their ticked items cascade), budgets with their lines and history, goals with their entries, obligation
     * links, subscriptions with their charges, EMI installments, split rows, transactions (refunds before the
     * expenses they point to), recurring occurrences and rules, EMI plans and loans (their entries are gone by
     * then), then cards (debit cards point at accounts), accounts, banks, payees and payers, then subcategories
     * before categories. Phase 13 records go first: reminders (they point at installments, charges, loans, cards and
     * occurrences), note links, tags, notes and their categories, and attachments (their files are deleted after the
     * commit). Correction history is kept and redacted with the other history rows.
     */
    public const PURGED_TABLES = [
        'financial_snapshots', 'what_if_scenarios', 'exports',
        'reminders', 'note_links', 'taggables', 'notes', 'note_categories', 'tags', 'attachments',
        'reconciliation_items', 'reconciliations', 'budget_period_results', 'budget_lines', 'budgets', 'goal_contributions', 'goals',
        'obligation_payments', 'subscription_charges', 'subscriptions', 'emi_installments',
        'transaction_splits', 'transactions', 'recurring_occurrences', 'recurring_rules', 'emis', 'loans',
        'cards', 'accounts', 'bank_institutions', 'contacts', 'categories',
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
        // Export files (Phase 11) are deleted with their rows; the paths are read before the rows go.
        $exportFiles = DB::table('exports')->where('user_id', $this->userId)->whereNotNull('storage_path')->pluck('storage_path')->all();
        // Attached files and documents (Phase 13), likewise.
        $documentFiles = DB::table('attachments')->where('user_id', $this->userId)->pluck('storage_path')->all();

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

            // Snapshot revision history is append-only (class D): only this job and retention may delete it (Phase 14).
            DB::statement("SET @pmm_protected_history = 'purge'");
            try {
                DB::table('snapshot_revisions')->where('user_id', $id)->delete();
            } finally {
                DB::statement('SET @pmm_protected_history = NULL');
            }

            // Phase 6 financial records (no other user can reference them: every foreign key includes user_id).
            DB::table('transactions')->where('user_id', $id)->whereNotNull('refund_of_transaction_id')->delete();
            foreach (self::PURGED_TABLES as $table) {
                if ($table === 'categories') {
                    DB::table('categories')->where('user_id', $id)->whereNotNull('parent_id')->delete();
                }
                if ($table === 'transactions') {
                    DB::table('transactions')->where('user_id', $id)->whereNotNull('refund_of_transaction_id')->delete();
                }
                DB::table($table)->where('user_id', $id)->delete();
            }
            DB::table('reference_sequences')->where('scope_key', $id)->delete();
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
        if ($exportFiles !== []) {
            Storage::disk('local')->delete($exportFiles);
        }
        if ($documentFiles !== []) {
            Storage::disk('local')->delete($documentFiles);
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('User deletion job failed.', ['user_reference' => User::query()->whereKey($this->userId)->value('reference'), 'exception' => $e::class]);
    }
}
