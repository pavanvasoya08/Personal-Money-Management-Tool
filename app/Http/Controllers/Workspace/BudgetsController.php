<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use App\Services\Planning\BudgetFigures;
use App\Services\Planning\BudgetManager;
use App\Services\Planning\PeriodCalculator;
use App\Support\MoneyInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Budgets (BDG), permission budgets.*. Limits are stored; spending is always worked out from the user's own
 * transactions (BudgetFigures). Records are loaded through ->ownedBy() and the Policy checks again.
 */
class BudgetsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request, BudgetFigures $figures): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $status = array_key_exists((string) $request->query('status'), BudgetManager::STATUSES) ? (string) $request->query('status') : ($bin ? null : 'active');

        $budgets = ($bin ? Budget::onlyTrashed() : Budget::query())->ownedBy($user)
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->orderBy('name')->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();

        $rows = $bin ? [] : $budgets->getCollection()->mapWithKeys(function (Budget $b) use ($figures) {
            $at = $figures->periodFor($b);

            return [$b->id => $at + ['figures' => $figures->figures($b, $at['period'])]];
        })->all();

        return view('workspace.budgets.index', ['budgets' => $budgets, 'rows' => $rows, 'bin' => $bin, 'status' => $status]);
    }

    public function show(Request $request, BudgetFigures $figures, PeriodCalculator $periods, string $reference): View
    {
        $budget = $this->owned($request, Budget::class, $reference);
        $at = $figures->periodFor($budget);
        $period = $at['period'];

        // Earlier or later periods of a repeating budget (?period=<a date inside it>), worked out live.
        $repeating = $budget->repeats && $budget->period_type !== 'custom';
        if ($repeating && is_string($request->query('period')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('period'))
            && $request->query('period') >= $budget->start_date->format('Y-m-d')) {
            $period = $periods->containing($budget->period_type, $request->query('period'), $figures->fyStart($budget->user_id));
        }
        $today = $figures->today($budget->user_id);
        $previous = $repeating ? $periods->previous($budget->period_type, $period, $figures->fyStart($budget->user_id)) : null;
        $next = $repeating ? $periods->next($budget->period_type, $period, $figures->fyStart($budget->user_id)) : null;

        return view('workspace.budgets.show', [
            'budget' => $budget,
            'period' => $period,
            'state' => $period->contains($today) ? 'current' : ($period->start > $today ? 'upcoming' : 'ended'),
            'figures' => $figures->figures($budget, $period),
            'previous' => $previous && $previous->end >= $budget->start_date->format('Y-m-d') ? $previous : null,
            'next' => $next && $next->start <= $today ? $next : null,
            'history' => DB::table('budget_period_results')->where('user_id', $request->user()->getKey())->where('budget_id', $budget->getKey())
                ->orderByDesc('period_start')->limit(24)->get(),
            'typeLabel' => PeriodCalculator::TYPES[$budget->period_type] ?? $budget->period_type,
        ]);
    }

    public function create(Request $request, BudgetFigures $figures): View
    {
        return view('workspace.budgets.form', [
            'budget' => null,
            'values' => ['period_type' => 'monthly', 'start_date' => $figures->today($request->user()->getKey()), 'repeats' => true, 'alert_threshold_percent' => 80, 'status' => 'active', 'lines' => []],
            'categoryOptions' => $this->categoryOptions($request->user(), []),
        ]);
    }

    public function store(Request $request, BudgetManager $budgets): RedirectResponse
    {
        $this->cleanBudgetAmounts($request);
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $budgets->create($request->user(), $data),
            fn (Budget $b) => $this->done('workspace.budgets.show', $b->reference, 'Budget created', $b->name.' ('.$b->reference.') was created.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $budget = $this->owned($request, Budget::class, $reference, 'update');
        $lines = DB::table('budget_lines')->where('user_id', $request->user()->getKey())->where('budget_id', $budget->getKey())
            ->get(['category_id', 'limit_amount'])->map(fn ($l) => (array) $l)->all();

        return view('workspace.budgets.form', [
            'budget' => $budget,
            'values' => [
                'period_type' => $budget->period_type, 'start_date' => $budget->start_date->format('Y-m-d'), 'end_date' => $budget->end_date->format('Y-m-d'),
                'repeats' => (bool) $budget->repeats, 'alert_threshold_percent' => $budget->alert_threshold_percent, 'status' => $budget->status, 'lines' => $lines,
            ],
            'categoryOptions' => $this->categoryOptions($request->user(), array_column($lines, 'category_id')),
        ]);
    }

    public function update(Request $request, BudgetManager $budgets, string $reference): RedirectResponse
    {
        $budget = $this->owned($request, Budget::class, $reference, 'update');
        $this->cleanBudgetAmounts($request);
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $budgets->update($request->user(), $budget, $data),
            fn () => $this->done('workspace.budgets.show', $budget->reference, 'Budget saved'));
    }

    public function destroy(Request $request, BudgetManager $budgets, string $reference): RedirectResponse
    {
        $budget = $this->owned($request, Budget::class, $reference, 'delete');

        return $this->attempt(fn () => $budgets->delete($request->user(), $budget),
            fn () => $this->done('workspace.budgets.index', [], 'Moved to the Recycle Bin', 'You can restore '.$budget->name.' with its categories and history.'));
    }

    public function restore(Request $request, BudgetManager $budgets, string $reference): RedirectResponse
    {
        $budget = $this->owned($request, Budget::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $budgets->restore($request->user(), $budget),
            fn () => $this->done('workspace.budgets.show', $budget->reference, 'Budget restored'));
    }

    public function forceDelete(Request $request, BudgetManager $budgets, string $reference): RedirectResponse
    {
        $budget = $this->owned($request, Budget::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $budgets->forceDelete($request->user(), $budget),
            fn () => $this->done('workspace.budgets.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /**
     * Expense categories, main categories first with their subcategories under them; archived ones only when the
     * budget already uses them.
     *
     * @param  list<string>  $keep
     * @return list<array{value: string, label: string}>
     */
    private function categoryOptions(User $user, array $keep): array
    {
        $all = Category::query()->ownedBy($user)->where('kind', 'expense')
            ->where(fn ($q) => $q->where('is_archived', false)->orWhereIn('id', $keep))
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'parent_id']);
        $options = [];
        foreach ($all->whereNull('parent_id') as $main) {
            $options[] = ['value' => $main->id, 'label' => $main->name];
            foreach ($all->where('parent_id', $main->id) as $sub) {
                $options[] = ['value' => $sub->id, 'label' => '— '.$sub->name];
            }
        }

        return $options;
    }

    private function cleanBudgetAmounts(Request $request): void
    {
        $this->cleanAmounts($request, ['total_limit']);
        if (is_array($request->input('lines'))) {
            $request->merge(['lines' => array_map(fn ($row) => is_array($row) ? ['limit_amount' => MoneyInput::clean($row['limit_amount'] ?? null)] + $row : $row, $request->input('lines'))]);
        }
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'period_type' => ['required', Rule::in(array_keys(PeriodCalculator::TYPES))],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2999-12-31'],
            'end_date' => ['nullable', 'required_if:period_type,custom', 'date_format:Y-m-d', 'before_or_equal:2999-12-31'],
            'repeats' => ['nullable', 'boolean'],
            'total_limit' => ['nullable', 'regex:'.MoneyInput::POSITIVE],
            'alert_threshold_percent' => ['nullable', 'integer', 'between:1,100'],
            'status' => ['nullable', Rule::in(array_keys(BudgetManager::STATUSES))],
            'lines' => ['nullable', 'array', 'max:60'],
            'lines.*.category_id' => ['nullable', 'string', 'max:26'],
            'lines.*.limit_amount' => ['nullable', 'string', 'max:20'],
        ];
    }
}
