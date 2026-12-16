<?php

namespace App\Console\Commands;

use App\Services\Snapshots\SnapshotManager;
use Illuminate\Console\Command;

/**
 * Creates last month's financial snapshot for every user whose local time has reached 02:00 on the 5th (D-11,
 * U-7). Runs every 15 minutes; idempotent (one snapshot per user per month); a failed user is retried next run.
 * Prints counts only.
 */
class GenerateSnapshots extends Command
{
    protected $signature = 'pmm:generate-snapshots';

    protected $description = 'Create last month\'s financial snapshots due at 02:00 on the 5th in each user\'s timezone';

    public function handle(SnapshotManager $snapshots): int
    {
        $result = $snapshots->runDue();
        $this->info("Snapshots created: {$result['created']}; failed (retried next run): {$result['failed']}");

        return self::SUCCESS;
    }
}
