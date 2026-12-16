<?php

namespace App\Console\Commands;

use App\Services\Help\StarterGuides;
use Illuminate\Console\Command;

/** Adds the starter Help & Guides content (Phase 13). Never overwrites or removes anything; safe to run again. */
class InstallHelpGuides extends Command
{
    protected $signature = 'pmm:help-guides';

    protected $description = 'Add the starter Help & Guides categories and articles that do not exist yet (never overwrites edits)';

    public function handle(StarterGuides $guides): int
    {
        $added = $guides->install();
        $this->info("Help categories added: {$added['categories']}. Articles added: {$added['articles']}.");

        return self::SUCCESS;
    }
}
