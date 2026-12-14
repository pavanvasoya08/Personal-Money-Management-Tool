<?php

namespace App\Services\Planning;

use App\Models\Budget;
use App\Models\User;
use App\Notifications\Planning\PlanningEmail;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Budget alerts (Financial Calculation Rules, Budgets; D-12): when an active budget's progress first reaches its
 * alert threshold in a period, one dashboard notification goes out, plus an email unless the user has turned
 * budget-alert emails off. Once per budget per period: the budget row is locked while checking and the
 * notification row itself records the period, so a second check in the same period sends nothing.
 *
 * Checked after every transaction change (once the change is committed) and by the daily planning command.
 */
final class BudgetAlerts
{
    public const TYPE = 'budget_alert';

    public function __construct(private readonly BudgetFigures $figures, private readonly DashboardNotifier $notifier) {}

    /** @return int alerts sent */
    public function check(User $user): int
    {
        $sent = 0;
        $ids = Budget::query()->ownedBy($user)->where('status', 'active')->whereNotNull('alert_threshold_percent')->pluck('id');
        foreach ($ids as $id) {
            $sent += DB::transaction(function () use ($user, $id): int {
                $budget = Budget::query()->ownedBy($user)->whereKey($id)->lockForUpdate()->first();
                if ($budget === null) {
                    return 0;
                }
                ['period' => $period, 'state' => $state] = $this->figures->periodFor($budget);
                if ($state !== 'current') {
                    return 0;
                }
                $figures = $this->figures->figures($budget, $period);
                $threshold = (int) $budget->alert_threshold_percent;
                if ($figures['limit'] === '0.00' || Money::compare($figures['progress'], (string) $threshold) < 0
                    || $this->notifier->exists($user, self::TYPE, ['budget_id' => $budget->getKey(), 'period_start' => $period->start])) {
                    return 0;
                }

                $url = route('workspace.budgets.show', $budget->reference);
                $message = "{$budget->name} has reached {$figures['progress']}% of its limit for {$period->label}.";
                $this->notifier->notify($user, self::TYPE, [
                    'kind' => self::TYPE, 'title' => 'Budget alert: '.$budget->name, 'message' => $message, 'url' => $url,
                    'budget_id' => $budget->getKey(), 'period_start' => $period->start, 'threshold' => $threshold,
                ]);
                if ($this->emailOn($user, 'email_budget_alerts')) {
                    $user->notify(new PlanningEmail(self::TYPE, 'Budget alert: '.$budget->name, $message, $url));
                }

                return 1;
            });
        }

        return $sent;
    }

    private function emailOn(User $user, string $column): bool
    {
        $value = DB::table('user_settings')->where('user_id', $user->getKey())->value($column);

        return $value === null ? true : (bool) $value;
    }
}
