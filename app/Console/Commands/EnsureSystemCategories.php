<?php

namespace App\Console\Commands;

use App\Services\Finance\SystemCategories;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Give every existing account the five system categories (accounts created before Phase 6). Safe to run any
 * number of times: an existing system category, even renamed, is never duplicated or changed.
 */
class EnsureSystemCategories extends Command
{
    protected $signature = 'pmm:ensure-system-categories';

    protected $description = 'Create the five system categories for accounts that do not have them yet';

    public function handle(SystemCategories $categories): int
    {
        $created = 0;
        $users = 0;
        DB::table('users')->orderBy('id')->select('id')->chunkById(200, function ($rows) use ($categories, &$created, &$users): void {
            foreach ($rows as $row) {
                $users++;
                $created += $categories->ensureFor((string) $row->id);
            }
        });
        $this->info("Checked {$users} accounts; created {$created} system ".($created === 1 ? 'category' : 'categories').'.');

        return self::SUCCESS;
    }
}
