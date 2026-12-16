<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\WhatIfScenario;
use App\Services\Simulator\ScenarioManager;
use App\Services\Simulator\WhatIfSimulator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * What If Financial Simulator (MRD Part 19; simulator.* keys). Scenarios belong to the signed-in user and are
 * addressed by id within the user's own rows. Running a scenario only reads real figures; it writes nothing but
 * the scenario itself.
 */
class SimulatorController extends Controller
{
    use HandlesFinanceRecords;

    private const INPUTS = ['months', 'income_pct', 'expense_pct', 'income_extra', 'expense_extra', 'prepay_emi', 'prepay_amount', 'prepay_month', 'prepay_mode', 'goal', 'goal_extra'];

    public function index(Request $request): View
    {
        $bin = $this->inBin($request);
        $list = ($bin ? WhatIfScenario::onlyTrashed() : WhatIfScenario::query())->ownedBy($request->user())
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', $this->like((string) $request->query('q'))))
            ->orderByDesc('updated_at')->paginate($this->perPage($request))->withQueryString();

        return view('workspace.simulator.index', ['scenarios' => $list, 'bin' => $bin]);
    }

    public function create(Request $request, WhatIfSimulator $simulator): View
    {
        return view('workspace.simulator.form', ['scenario' => null, 'baseline' => $simulator->baseline($request->user()), 'values' => WhatIfSimulator::neutral(24)]);
    }

    public function store(Request $request, ScenarioManager $scenarios): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']] + $this->rules());

        return $this->attempt(fn () => $scenarios->create($request->user(), $data['name'], $request->only(self::INPUTS)),
            fn (WhatIfScenario $s) => $this->done('workspace.simulator.show', $s->id, 'Scenario saved', 'These are projections only; your real records are unchanged.'));
    }

    public function show(Request $request, string $id): View
    {
        $scenario = $this->owned($request, WhatIfScenario::class, $id, column: 'id');

        return view('workspace.simulator.show', ['scenario' => $scenario]);
    }

    public function edit(Request $request, WhatIfSimulator $simulator, string $id): View
    {
        $scenario = $this->owned($request, WhatIfScenario::class, $id, 'update', column: 'id');

        return view('workspace.simulator.form', ['scenario' => $scenario, 'baseline' => $simulator->baseline($request->user()), 'values' => (array) $scenario->assumptions]);
    }

    public function update(Request $request, ScenarioManager $scenarios, string $id): RedirectResponse
    {
        $scenario = $this->owned($request, WhatIfScenario::class, $id, 'update', column: 'id');
        $data = $request->validate(['name' => ['required', 'string', 'max:150']] + $this->rules());

        return $this->attempt(fn () => $scenarios->update($request->user(), $scenario, $data['name'], $request->only(self::INPUTS)),
            fn () => $this->done('workspace.simulator.show', $scenario->id, 'Scenario saved and run again'));
    }

    public function run(Request $request, ScenarioManager $scenarios, string $id): RedirectResponse
    {
        $scenario = $this->owned($request, WhatIfScenario::class, $id, 'update', column: 'id');

        return $this->attempt(fn () => $scenarios->run($request->user(), $scenario),
            fn () => $this->done('workspace.simulator.show', $scenario->id, 'Scenario run on today\'s figures'));
    }

    public function destroy(Request $request, ScenarioManager $scenarios, string $id): RedirectResponse
    {
        $scenario = $this->owned($request, WhatIfScenario::class, $id, 'delete', column: 'id');

        return $this->attempt(fn () => $scenarios->delete($request->user(), $scenario),
            fn () => $this->done('workspace.simulator.index', [], 'Moved to the Recycle Bin', 'You can restore '.$scenario->name.'.'));
    }

    public function restore(Request $request, ScenarioManager $scenarios, string $id): RedirectResponse
    {
        $scenario = $this->owned($request, WhatIfScenario::class, $id, 'restore', trashed: true, column: 'id');

        return $this->attempt(fn () => $scenarios->restore($request->user(), $scenario),
            fn () => $this->done('workspace.simulator.show', $scenario->id, 'Scenario restored'));
    }

    public function forceDelete(Request $request, ScenarioManager $scenarios, string $id): RedirectResponse
    {
        $scenario = $this->owned($request, WhatIfScenario::class, $id, 'forceDelete', trashed: true, column: 'id');

        return $this->attempt(fn () => $scenarios->forceDelete($request->user(), $scenario),
            fn () => $this->done('workspace.simulator.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** Shape checks; the simulator validates the values and the plan and goal references against the baseline. */
    private function rules(): array
    {
        return [
            'months' => ['required', 'integer', 'between:1,60'],
            'income_pct' => ['nullable', 'string', 'max:10'], 'expense_pct' => ['nullable', 'string', 'max:10'],
            'income_extra' => ['nullable', 'string', 'max:20'], 'expense_extra' => ['nullable', 'string', 'max:20'],
            'prepay_emi' => ['nullable', 'string', 'max:20'], 'prepay_amount' => ['nullable', 'string', 'max:20'],
            'prepay_month' => ['nullable', 'integer', 'between:1,60'], 'prepay_mode' => ['nullable', 'string', 'max:20'],
            'goal' => ['nullable', 'string', 'max:20'], 'goal_extra' => ['nullable', 'string', 'max:20'],
        ];
    }
}
