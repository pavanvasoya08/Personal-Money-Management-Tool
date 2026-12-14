<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Planning\BudgetAlerts;
use App\Services\Planning\BudgetHistory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily planning work (Phase 8): store the results of budget periods that have ended (budget history) and check
 * budget alerts again, for every account that has budgets. Safe to run more than once a day: history is stored
 * once per period and an alert goes out once per budget per period. Reports counts only, never an amount.
 */
class PlanningDaily extends Command
{
    protected $signature = 'pmm:planning-daily';

    protected $description = 'Store ended budget periods in budget history and check budget alerts';

    public function handle(BudgetHistory $history, BudgetAlerts $alerts): int
    {
        $stored = 0;
        $sent = 0;
        $userIds = DB::table('budgets')->whereNull('deleted_at')->distinct()->pluck('user_id');
        foreach ($userIds as $id) {
            $user = User::query()->where('status', 'active')->find($id);
            if ($user === null) {
                continue;
            }
            $stored += $history->record($user);
            $sent += $alerts->check($user);
        }
        $this->info("Budget periods stored: {$stored}. Alerts sent: {$sent}.");

        return self::SUCCESS;
    }
}
