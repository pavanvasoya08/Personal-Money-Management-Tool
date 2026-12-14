<?php

namespace App\Services\Planning;

use App\Models\Budget;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Budget history (MRD Part 14; Schema, budget_period_results): when a period has ended, its limit, spending and
 * line results are stored once (unique per budget and period start). Stored results are a record: later edits
 * to that period's transactions or to the budget do not change them. Written by the daily planning command; a
 * missed day is caught up (at most the last 24 ended periods of a budget are filled in).
 */
final class BudgetHistory
{
    private const CATCH_UP = 24;

    public function __construct(private readonly BudgetFigures $figures, private readonly PeriodCalculator $periods) {}

    /** @return int results stored */
    public function record(User $user): int
    {
        $stored = 0;
        $today = $this->figures->today((string) $user->getKey());
        $fy = $this->figures->fyStart((string) $user->getKey());

        foreach (Budget::query()->ownedBy($user)->get() as $budget) {
            $ended = [];
            $first = $this->figures->firstPeriod($budget);
            if (! $budget->repeats || $budget->period_type === 'custom') {
                if ($first->end < $today) {
                    $ended[] = $first;
                }
            } else {
                $period = $this->periods->previous($budget->period_type, $this->periods->containing($budget->period_type, $today, $fy), $fy);
                while (count($ended) < self::CATCH_UP && $period->end >= $first->start) {
                    $ended[] = $period;
                    $period = $this->periods->previous($budget->period_type, $period, $fy);
                }
            }

            foreach ($ended as $period) {
                if (DB::table('budget_period_results')->where('budget_id', $budget->getKey())->where('period_start', $period->start)->exists()) {
                    continue;
                }
                $f = $this->figures->figures($budget, $period);
                $now = now('UTC')->format('Y-m-d H:i:s');
                $stored += DB::table('budget_period_results')->insertOrIgnore([
                    'id' => (string) Str::ulid(), 'user_id' => $user->getKey(), 'budget_id' => $budget->getKey(),
                    'period_start' => $period->start, 'period_end' => $period->end,
                    'limit_total' => $f['limit'], 'spent_total' => $f['spent'],
                    'lines' => json_encode(array_map(fn ($l) => ['category_id' => $l['category_id'], 'name' => $l['name'], 'limit' => $l['limit'], 'spent' => $l['spent']], $f['lines']), JSON_UNESCAPED_UNICODE),
                    'created_by' => null, 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        return $stored;
    }
}
