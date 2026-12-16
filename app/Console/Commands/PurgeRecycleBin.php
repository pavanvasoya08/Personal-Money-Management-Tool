<?php

namespace App\Console\Commands;

use App\Services\Logging\AuditLogger;
use App\Services\Records\RecycleBin;
use Illuminate\Console\Command;

/**
 * The 60-day Recycle Bin purge (MRD Part 25; matrix note 9: a system job, not a user action). Records deleted
 * more than 60 days ago are deleted permanently through each module's own permanent deletion, so redaction,
 * snapshot line removal, export discarding and file removal all apply. A record still used by a deleted record
 * that has not expired yet is skipped and tried again at the next run. --dry-run only counts.
 */
class PurgeRecycleBin extends Command
{
    protected $signature = 'pmm:purge-recycle-bin {--dry-run : Count what would be deleted without deleting it}';

    protected $description = 'Permanently delete Recycle Bin records deleted more than 60 days ago';

    public function handle(RecycleBin $bin, AuditLogger $audit): int
    {
        $dry = (bool) $this->option('dry-run');
        $result = $bin->purgeExpired($dry);
        $this->info(($dry ? 'Would delete' : 'Deleted').": {$result['deleted']} records of {$result['users']} accounts".($dry ? '' : "; skipped (still in use): {$result['skipped']}").'.');
        if (! $dry && $result['deleted'] + $result['skipped'] > 0) {
            $audit->log('recycle_bin.purged', null, null, 'recycle_bin', $result);
        }

        return self::SUCCESS;
    }
}
