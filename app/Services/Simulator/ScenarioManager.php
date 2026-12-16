<?php

namespace App\Services\Simulator;

use App\Models\User;
use App\Models\WhatIfScenario;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use Illuminate\Support\Facades\DB;

/**
 * Saved What If scenarios. The only table written is what_if_scenarios: the baseline (a copy of the real
 * figures when the scenario runs), the assumptions and the projected results. Scenarios go to the Recycle Bin
 * like other records. Nothing here changes a real record or sends a notification (MRD Part 19).
 */
final class ScenarioManager
{
    public function __construct(
        private readonly WhatIfSimulator $simulator,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
    ) {}

    /** @param  array<string, mixed>  $input */
    public function create(User $owner, string $name, array $input): WhatIfScenario
    {
        $baseline = $this->simulator->baseline($owner);
        $assume = WhatIfSimulator::assumptions($input, $baseline);

        return DB::transaction(function () use ($owner, $name, $baseline, $assume): WhatIfScenario {
            $scenario = WhatIfScenario::newForOwner($owner, ['name' => self::name($name), 'baseline' => $baseline, 'assumptions' => $assume,
                'results' => $this->results($baseline, $assume), 'last_run_at' => now('UTC')]);
            $scenario->forceFill(['created_by' => $owner->getKey(), 'updated_by' => $owner->getKey()])->save();
            $this->history->record($owner, 'simulator.created', 'simulator', 'What If scenario created', $scenario);

            return $scenario;
        });
    }

    /** Save new assumptions (and name) and run again from a fresh baseline. @param  array<string, mixed>  $input */
    public function update(User $actor, WhatIfScenario $scenario, string $name, array $input): WhatIfScenario
    {
        $baseline = $this->simulator->baseline($actor);
        $assume = WhatIfSimulator::assumptions($input, $baseline);

        return DB::transaction(function () use ($actor, $scenario, $name, $baseline, $assume): WhatIfScenario {
            $scenario->forceFill(['name' => self::name($name), 'baseline' => $baseline, 'assumptions' => $assume,
                'results' => $this->results($baseline, $assume), 'last_run_at' => now('UTC'), 'updated_by' => $actor->getKey()])->save();
            $this->history->record($actor, 'simulator.updated', 'simulator', 'What If scenario edited', $scenario, ['name', 'assumptions']);

            return $scenario;
        });
    }

    /** Run again with the same assumptions on today's real figures. */
    public function run(User $actor, WhatIfScenario $scenario): WhatIfScenario
    {
        $baseline = $this->simulator->baseline($actor);
        // Plans or goals that no longer exist (paid off, deleted) drop out of the assumptions.
        $assume = WhatIfSimulator::assumptions(array_merge((array) $scenario->assumptions, [
            'prepay_emi' => in_array($scenario->assumptions['prepay_emi'] ?? null, array_column($baseline['emis'], 'reference'), true) ? $scenario->assumptions['prepay_emi'] : '',
            'goal' => in_array($scenario->assumptions['goal'] ?? null, array_column($baseline['goals'], 'reference'), true) ? $scenario->assumptions['goal'] : '',
        ]), $baseline);
        $scenario->forceFill(['baseline' => $baseline, 'assumptions' => $assume, 'results' => $this->results($baseline, $assume),
            'last_run_at' => now('UTC'), 'updated_by' => $actor->getKey()])->save();

        return $scenario;
    }

    public function delete(User $actor, WhatIfScenario $scenario): void
    {
        $this->lifecycle->softDelete($actor, $scenario, 'simulator', 'this scenario', '');
    }

    public function restore(User $actor, WhatIfScenario $scenario): void
    {
        $this->lifecycle->restore($actor, $scenario, 'simulator', 'this scenario');
    }

    public function forceDelete(User $actor, WhatIfScenario $scenario): void
    {
        $this->lifecycle->forceDelete($actor, $scenario, 'simulator', 'this scenario');
    }

    /** @return array{scenario: array<string, mixed>, current: array<string, mixed>} */
    private function results(array $baseline, array $assume): array
    {
        return ['scenario' => WhatIfSimulator::project($baseline, $assume), 'current' => WhatIfSimulator::project($baseline, WhatIfSimulator::neutral((int) $assume['months']))];
    }

    private static function name(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 150) {
            throw new FinanceRuleViolation('Give the scenario a name of up to 150 characters.', 'name');
        }

        return $name;
    }
}
