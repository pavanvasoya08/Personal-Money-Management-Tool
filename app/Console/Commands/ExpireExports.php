<?php

namespace App\Console\Commands;

use App\Services\Exports\Exporter;
use Illuminate\Console\Command;

/**
 * Deletes export files whose 24 hours are over and marks them expired (R-8). Idempotent; prints a count only.
 */
class ExpireExports extends Command
{
    protected $signature = 'pmm:expire-exports';

    protected $description = 'Delete export files older than 24 hours (never touches financial records)';

    public function handle(Exporter $exporter): int
    {
        $this->info('Export files removed: '.$exporter->expire());

        return self::SUCCESS;
    }
}
