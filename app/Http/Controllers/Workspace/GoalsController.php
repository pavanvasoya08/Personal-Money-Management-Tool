<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Services\Planning\GoalManager;
use App\Support\MoneyInput;
use App\Support\UserTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Financial goals (GOL), permission goals.*: targets, contributions and withdrawals. */
class GoalsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request, GoalManager $goals): View
    {
        $bin = $this->inBin($request);
        $status = in_array($request->query('status'), ['active', 'achieved'], true) ? (string) $request->query('status') : null;
        $list = ($bin ? Goal::onlyTrashed() : Goal::query())->ownedBy($request->user())
            ->with(['linkedAccount' => fn ($q) => $q->withTrashed()])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("FIELD(status, 'active', 'achieved')")->orderByRaw('target_date IS NULL')->orderBy('target_date')->orderBy('name')
            ->paginate($this->perPage($request))->withQueryString();

        return view('workspace.goals.index', [
            'goals' => $list, 'bin' => $bin, 'status' => $status,
            'figures' => $list->getCollection()->mapWithKeys(fn (Goal $g) => [$g->id => $goals->figures($g)])->all(),
        ]);
    }

    public function show(Request $request, GoalManager $goals, string $reference): View
    {
        $goal = $this->owned($request, Goal::class, $reference);
        $goal->load(['linkedAccount' => fn ($q) => $q->withTrashed()]);
        $user = $request->user();
        $entries = GoalContribution::query()->ownedBy($user)->where('goal_id', $goal->getKey())
            ->orderByDesc('occurred_at')->orderByDesc('id')->get();
        $transfers = DB::table('transactions')->where('user_id', $user->getKey())->whereIn('id', $entries->pluck('transaction_id')->filter())
            ->pluck('reference', 'id');
        $tz = (string) (DB::table('user_settings')->where('user_id', $user->getKey())->value('timezone') ?: config('pmm.default_user_timezone'));

        return view('workspace.goals.show', [
            'goal' => $goal,
            'figures' => $goals->figures($goal),
            'entries' => $entries,
            'transfers' => $transfers,
            'accounts' => Account::query()->ownedBy($user)->where('status', '<>', 'closed')->when($goal->linked_account_id, fn ($q, $id) => $q->whereKeyNot($id))->orderBy('name')->get(['id', 'name', 'account_number_last4']),
            'now' => UserTime::toLocal(now('UTC'), $tz)->format('Y-m-d\TH:i'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('workspace.goals.form', ['goal' => null, 'accounts' => $this->accounts($request, null)]);
    }

    public function store(Request $request, GoalManager $goals): RedirectResponse
    {
        $this->cleanAmounts($request, ['target_amount']);
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $goals->create($request->user(), $data),
            fn (Goal $g) => $this->done('workspace.goals.show', $g->reference, 'Goal created', 'Add money to '.$g->name.' whenever you set some aside.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $goal = $this->owned($request, Goal::class, $reference, 'update');

        return view('workspace.goals.form', ['goal' => $goal, 'accounts' => $this->accounts($request, $goal)]);
    }

    public function update(Request $request, GoalManager $goals, string $reference): RedirectResponse
    {
        $goal = $this->owned($request, Goal::class, $reference, 'update');
        $this->cleanAmounts($request, ['target_amount']);
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $goals->update($request->user(), $goal, $data),
            fn () => $this->done('workspace.goals.show', $goal->reference, 'Goal saved'));
    }

    public function contribute(Request $request, GoalManager $goals, string $reference): RedirectResponse
    {
        $goal = $this->owned($request, Goal::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate([
            'direction' => ['required', Rule::in(array_keys(GoalManager::DIRECTIONS))],
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'note' => ['nullable', 'string', 'max:255'],
            'move_money' => ['nullable', 'boolean'],
            'account' => ['nullable', 'required_if:move_money,1', 'string', 'max:40'],
        ], [
            'amount.required' => 'Enter an amount.', 'amount.regex' => 'Enter an amount greater than zero, with at most two decimals.',
            'account.required_if' => 'Choose the account the money moves from or to.',
        ]);

        return $this->attempt(fn () => $goals->contribute($request->user(), $goal, $data),
            fn (GoalContribution $c) => $this->done('workspace.goals.show', $goal->reference,
                $c->direction === 'contribution' ? 'Money added' : 'Money taken out',
                $c->transaction_id ? 'The transfer was recorded in Transactions too.' : ''));
    }

    public function removeEntry(Request $request, GoalManager $goals, string $reference, string $entry): RedirectResponse
    {
        $goal = $this->owned($request, Goal::class, $reference, 'update');

        return $this->attempt(fn () => $goals->removeContribution($request->user(), $goal, $entry),
            fn () => $this->done('workspace.goals.show', $goal->reference, 'Entry removed', 'A linked transfer stays in Transactions; delete it there if it was a mistake.'));
    }

    public function destroy(Request $request, GoalManager $goals, string $reference): RedirectResponse
    {
        $goal = $this->owned($request, Goal::class, $reference, 'delete');

        return $this->attempt(fn () => $goals->delete($request->user(), $goal),
            fn () => $this->done('workspace.goals.index', [], 'Moved to the Recycle Bin', 'You can restore '.$goal->name.' with its entries.'));
    }

    public function restore(Request $request, GoalManager $goals, string $reference): RedirectResponse
    {
        $goal = $this->owned($request, Goal::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $goals->restore($request->user(), $goal),
            fn () => $this->done('workspace.goals.show', $goal->reference, 'Goal restored'));
    }

    public function forceDelete(Request $request, GoalManager $goals, string $reference): RedirectResponse
    {
        $goal = $this->owned($request, Goal::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $goals->forceDelete($request->user(), $goal),
            fn () => $this->done('workspace.goals.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** @return array<string, string> */
    private function accounts(Request $request, ?Goal $goal): array
    {
        return Account::query()->ownedBy($request->user())
            ->where(fn ($q) => $q->where('status', '<>', 'closed')->when($goal?->linked_account_id, fn ($w, $id) => $w->orWhere('id', $id)))
            ->orderBy('name')->get(['id', 'name', 'account_number_last4'])
            ->mapWithKeys(fn (Account $a) => [$a->id => $a->name.($a->account_number_last4 ? ' ••'.$a->account_number_last4 : '')])->all();
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'target_amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'target_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2999-12-31'],
            'linked_account_id' => ['nullable', 'string', 'size:26'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
