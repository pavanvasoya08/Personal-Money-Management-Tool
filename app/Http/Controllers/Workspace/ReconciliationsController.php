<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Reconciliation;
use App\Services\Finance\ReconciliationManager;
use App\Support\MoneyInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Account reconciliation (MRD Part 15), permission reconciliation.*: compare an account or card with its
 * statement by ticking the entries that appear on it. Records are loaded through ->ownedBy() (another user's
 * reconciliation is "not found") and the Policy checks again; nothing is imported from a bank.
 */
class ReconciliationsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $bin = $this->inBin($request);
        $status = in_array($request->query('status'), ['in_progress', 'completed'], true) ? (string) $request->query('status') : null;

        $reconciliations = ($bin ? Reconciliation::onlyTrashed() : Reconciliation::query())->ownedBy($request->user())
            ->with(['account' => fn ($q) => $q->withTrashed(), 'card' => fn ($q) => $q->withTrashed()])
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("FIELD(status, 'in_progress', 'completed')")->orderByDesc('statement_date')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        return view('workspace.reconciliations.index', ['reconciliations' => $reconciliations, 'bin' => $bin, 'status' => $status]);
    }

    public function create(Request $request, ReconciliationManager $manager): View
    {
        return view('workspace.reconciliations.create', [
            'holdingOptions' => $manager->holdingOptions($request->user()),
            'holding' => is_string($request->query('holding')) ? $request->query('holding') : null,
        ]);
    }

    public function store(Request $request, ReconciliationManager $manager): RedirectResponse
    {
        $this->cleanAmounts($request, ['statement_closing_balance']);
        $data = $request->validate($this->rules() + ['holding' => ['required', 'string', 'max:40']], $this->messages());

        return $this->attempt(fn () => $manager->create($request->user(), $data),
            fn (Reconciliation $r) => $this->done('workspace.reconciliations.show', $r->getKey(), 'Reconciliation started', 'Tick each entry that appears on the statement.'));
    }

    public function show(Request $request, ReconciliationManager $manager, string $id): View
    {
        $reconciliation = $this->owned($request, Reconciliation::class, $id, column: 'id');
        [$column, $holding] = $manager->holdingOf($reconciliation);

        return view('workspace.reconciliations.show', [
            'reconciliation' => $reconciliation,
            'holding' => $holding,
            'isCard' => $column === 'card_id',
            'figures' => $manager->figures($reconciliation),
            'entries' => $manager->entries($reconciliation),
        ]);
    }

    /** There is no separate edit screen: the statement details are changed on the reconciliation itself. */
    public function edit(Request $request, string $id): RedirectResponse
    {
        $this->owned($request, Reconciliation::class, $id, 'update', column: 'id');

        return redirect()->route('workspace.reconciliations.show', $id);
    }

    /** Save the statement details and ticks; with action=complete, also complete it (difference must be ₹0.00). */
    public function update(Request $request, ReconciliationManager $manager, string $id): RedirectResponse
    {
        $reconciliation = $this->owned($request, Reconciliation::class, $id, 'update', column: 'id');
        $this->cleanAmounts($request, ['statement_closing_balance']);
        $data = $request->validate($this->rules() + ['cleared' => ['nullable', 'array', 'max:5000'], 'cleared.*' => ['string', 'size:26']], $this->messages());
        $complete = $request->input('action') === 'complete';

        return $this->attempt(function () use ($manager, $request, $reconciliation, $data, $complete) {
            $saved = $manager->update($request->user(), $reconciliation, $data);

            return $complete ? $manager->complete($request->user(), $saved) : $saved;
        }, fn (Reconciliation $r) => $complete
            ? $this->done('workspace.reconciliations.show', $r->getKey(), 'Reconciliation completed', 'Your records match the statement.')
            : $this->done('workspace.reconciliations.show', $r->getKey(), 'Progress saved'));
    }

    public function destroy(Request $request, ReconciliationManager $manager, string $id): RedirectResponse
    {
        $reconciliation = $this->owned($request, Reconciliation::class, $id, 'delete', column: 'id');

        return $this->attempt(fn () => $manager->delete($request->user(), $reconciliation),
            fn () => $this->done('workspace.reconciliations.index', [], 'Moved to the Recycle Bin', 'Its ticks are released; you can restore it.'));
    }

    public function restore(Request $request, ReconciliationManager $manager, string $id): RedirectResponse
    {
        $reconciliation = $this->owned($request, Reconciliation::class, $id, 'restore', trashed: true, column: 'id');

        return $this->attempt(fn () => $manager->restore($request->user(), $reconciliation),
            fn () => $this->done('workspace.reconciliations.show', $reconciliation->getKey(), 'Reconciliation restored'));
    }

    public function forceDelete(Request $request, ReconciliationManager $manager, string $id): RedirectResponse
    {
        $reconciliation = $this->owned($request, Reconciliation::class, $id, 'forceDelete', trashed: true, column: 'id');

        return $this->attempt(fn () => $manager->forceDelete($request->user(), $reconciliation),
            fn () => $this->done('workspace.reconciliations.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'statement_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2999-12-31'],
            'statement_closing_balance' => ['required', 'regex:'.MoneyInput::SIGNED],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'holding.required' => 'Choose the account or card to reconcile.',
            'statement_date.required' => 'Enter the statement date.',
            'statement_date.date_format' => 'Enter a valid date.',
            'statement_closing_balance.required' => 'Enter the closing balance shown on the statement.',
            'statement_closing_balance.regex' => 'Enter an amount with at most two decimals (use a minus sign for a negative balance).',
        ];
    }
}
