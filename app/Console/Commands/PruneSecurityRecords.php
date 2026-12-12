<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Nightly retention for the records Phase 5 owns (D-02, U-4, N-7):
 *   one-time codes and email/mobile change requests  30 days after completion, invalidation or expiry
 *   login history 2 years · activity history 5 years · audit history and transaction correction history 8 years
 *   notification dispatch records 1 year · read Dashboard Notifications 90 days (unread ones are kept)
 * Active verification requests are never deleted early (retention_from is their future expiry). Deleting
 * temporary records never removes the related login, activity or audit events.
 */
class PruneSecurityRecords extends Command
{
    protected $signature = 'pmm:prune-security-records {--dry-run : Count what would be deleted without deleting}';

    protected $description = 'Delete security and notification records whose retention period has ended';

    public function handle(): int
    {
        $now = now('UTC');
        $plain = [
            'email_otp_challenges' => ['retention_from', $now->copy()->subDays(30)],
            'email_change_requests' => ['retention_from', $now->copy()->subDays(30)],
            'mobile_change_requests' => ['retention_from', $now->copy()->subDays(30)],
        ];
        $protected = [
            'login_histories' => ['created_at', $now->copy()->subYears(2)],
            'activity_logs' => ['created_at', $now->copy()->subYears(5)],
            'audit_logs' => ['created_at', $now->copy()->subYears(8)],
            'transaction_corrections' => ['created_at', $now->copy()->subYears(8)],
            'notification_dispatches' => ['created_at', $now->copy()->subYear()],
        ];

        foreach ($plain as $table => [$column, $before]) {
            $this->prune($table, $column, $before, false);
        }
        foreach ($protected as $table => [$column, $before]) {
            $this->prune($table, $column, $before, true);
        }

        $readNotifications = DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', $now->copy()->subDays(90));
        $this->report('notifications (read)', $this->option('dry-run') ? $readNotifications->count() : $readNotifications->delete());

        return self::SUCCESS;
    }

    private function prune(string $table, string $column, \DateTimeInterface $before, bool $appendOnly): void
    {
        $query = DB::table($table)->where($column, '<', $before);
        if ($this->option('dry-run')) {
            $this->report($table, $query->count());

            return;
        }

        if (! $appendOnly) {
            $this->report($table, $query->delete());

            return;
        }

        // Append-only history: only the retention job may delete, with the purge flag set for this statement.
        DB::statement("SET @pmm_protected_history = 'purge'");
        try {
            $this->report($table, $query->delete());
        } finally {
            DB::statement('SET @pmm_protected_history = NULL');
        }
    }

    private function report(string $table, int $count): void
    {
        $this->line(sprintf('%-30s %d', $table, $count));
    }
}
