<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Http\Controllers\Workspace\Concerns\ObligationOptions;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Services\Obligations\Clock;
use App\Services\Obligations\RecurringManager;
use App\Support\MoneyInput;
use App\Support\Recurrence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Recurring transactions (REC), permission recurring.*: rules, occurrences waiting for confirmation, confirm and skip. */
class RecurringController extends Controller
{
    use HandlesFinanceRecords, ObligationOptions;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $type = array_key_exists((string) $request->query('type'), RecurringManager::TYPES) ? (string) $request->query('type') : null;
        $status = array_key_exists((string) $request->query('status'), RecurringManager::STATUSES) ? (string) $request->query('status') : null;
        $list = ($bin ? RecurringRule::onlyTrashed() : RecurringRule::query())->ownedBy($user)
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->when($type, fn ($q, $t) => $q->where('txn_type', $t))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("FIELD(status, 'active', 'paused', 'ended')")->orderByRaw('next_due_date IS NULL')->orderBy('next_due_date')->orderBy('name')
            ->paginate($this->perPage($request))->withQueryString();
        $today = Clock::today((string) $user->getKey());

        return view('workspace.recurring.index', [
            'rules' => $list, 'bin' => $bin, 'type' => $type, 'status' => $status, 'today' => $today,
            'pending' => $bin ? collect() : $this->pending((string) $user->getKey()),
            'upcoming' => $bin ? [] : $this->upcoming($user, $today, 30),
        ]);
    }

    public function show(Request $request, string $reference): View
    {
        $rule = $this->owned($request, RecurringRule::class, $reference);
        $user = $request->user();
        $occurrences = RecurringOccurrence::query()->ownedBy($user)->where('recurring_rule_id', $rule->getKey())->orderByDesc('due_date')->limit(120)->get();
        $transactions = DB::table('transactions')->where('user_id', $user->getKey())->whereIn('recurring_occurrence_id', $occurrences->modelKeys())
            ->get(['recurring_occurrence_id', 'reference', 'amount', 'occurred_at', 'deleted_at'])->keyBy('recurring_occurrence_id');

        return view('workspace.recurring.show', [
            'rule' => $rule, 'occurrences' => $occurrences, 'transactions' => $transactions, 'labels' => $this->labels($rule),
            'next' => $rule->status === 'active' && $rule->next_due_date ? Recurrence::between($rule->start_date->format('Y-m-d'), $rule->frequency, (int) $rule->interval, $rule->next_due_date->format('Y-m-d'), $rule->end_date?->format('Y-m-d') ?? '9999-12-31', 5) : [],
        ]);
    }

    public function create(Request $request): View
    {
        return view('workspace.recurring.form', $this->formData($request, null) + ['type' => array_key_exists((string) $request->query('type'), RecurringManager::TYPES) ? $request->query('type') : 'expense']);
    }

    public function store(Request $request, RecurringManager $recurring): RedirectResponse
    {
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate($this->rules(true), $this->messages());

        return $this->attempt(fn () => $recurring->create($request->user(), $data),
            fn (RecurringRule $r) => $this->done('workspace.recurring.show', $r->reference, 'Recurring transaction added', 'On each due date it waits for you to confirm it. Nothing is recorded until you do.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'update');

        return view('workspace.recurring.form', $this->formData($request, $rule) + ['type' => $rule->txn_type]);
    }

    public function update(Request $request, RecurringManager $recurring, string $reference): RedirectResponse
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate($this->rules(false), $this->messages());

        return $this->attempt(fn () => $recurring->update($request->user(), $rule, $data),
            fn () => $this->done('workspace.recurring.show', $rule->reference, 'Recurring transaction saved', 'Confirmed transactions stay as they were.'));
    }

    /** The confirmation screen: the expected transaction, ready to adjust. */
    public function confirmForm(Request $request, string $reference, string $occurrence): View
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'update');
        $user = $request->user();
        $row = RecurringOccurrence::query()->ownedBy($user)->where('recurring_rule_id', $rule->getKey())->whereKey($occurrence)->firstOrFail();
        $holding = $rule->source_card_id ? 'card:'.$rule->source_card_id : ($rule->source_account_id ? 'account:'.$rule->source_account_id : null);
        $time = substr($this->nowInput($user), 11);

        return view('workspace.recurring.confirm', [
            'rule' => $rule, 'occurrence' => $row, 'labels' => $this->labels($rule),
            'defaults' => [
                'amount' => (string) $rule->amount, 'occurred_at' => $row->due_date->format('Y-m-d').'T'.$time,
                'holding' => $holding, 'from' => $rule->source_account_id ? 'account:'.$rule->source_account_id : null,
                'to' => $rule->destination_card_id ? 'card:'.$rule->destination_card_id : ($rule->destination_account_id ? 'account:'.$rule->destination_account_id : null),
                'category_id' => $rule->category_id, 'description' => $rule->description ?? $rule->name, 'contact_id' => $rule->contact_id, 'payment_method_id' => $rule->payment_method_id,
            ],
            'holdings' => $this->holdingOptions($user, $rule->txn_type === 'expense', [$rule->source_account_id, $rule->source_card_id]),
            'destinations' => $this->holdingOptions($user, true, [$rule->destination_account_id, $rule->destination_card_id], ['credit', 'prepaid']),
            'categories' => $rule->txn_type === 'transfer' ? [] : $this->categoryOptionsOf($user, $rule->txn_type, $rule->category_id),
            'contacts' => $this->contactOptions($user, $rule->contact_id),
            'methods' => $this->paymentMethodOptions($rule->payment_method_id),
        ]);
    }

    public function confirm(Request $request, RecurringManager $recurring, string $reference, string $occurrence): RedirectResponse
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'update');
        $row = RecurringOccurrence::query()->ownedBy($request->user())->where('recurring_rule_id', $rule->getKey())->whereKey($occurrence)->firstOrFail();
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate([
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'holding' => [$rule->txn_type === 'transfer' ? 'nullable' : 'required', 'string', 'max:40'],
            'from' => [$rule->txn_type === 'transfer' ? 'required' : 'nullable', 'string', 'max:40'],
            'to' => [$rule->txn_type === 'transfer' ? 'required' : 'nullable', 'string', 'max:40'],
            'category_id' => [$rule->txn_type === 'transfer' ? 'nullable' : 'required', 'string', 'max:26'],
            'contact_id' => ['nullable', 'string', 'max:26'],
            'payment_method_id' => ['nullable', 'string', 'max:26'],
            'description' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ], ['amount.regex' => 'Enter an amount greater than zero, with at most two decimals.']);

        return $this->attemptWithDuplicates(fn () => $recurring->confirm($request->user(), $rule, $row, $data),
            fn ($t) => $this->done('workspace.recurring.show', $rule->reference, 'Transaction recorded', $t->reference.' was added to Transactions.'));
    }

    public function skip(Request $request, RecurringManager $recurring, string $reference, string $occurrence): RedirectResponse
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'update');
        $row = RecurringOccurrence::query()->ownedBy($request->user())->where('recurring_rule_id', $rule->getKey())->whereKey($occurrence)->firstOrFail();

        return $this->attempt(fn () => $recurring->skip($request->user(), $rule, $row),
            fn () => $this->done('workspace.recurring.show', $rule->reference, 'Occurrence skipped', 'Nothing was recorded for it.'));
    }

    public function status(Request $request, RecurringManager $recurring, string $reference, string $action): RedirectResponse
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'update');
        $titles = ['pause' => 'Paused', 'resume' => 'Resumed', 'end' => 'Ended'];

        return $this->attempt(fn () => $recurring->changeStatus($request->user(), $rule, $action),
            fn () => $this->done('workspace.recurring.show', $rule->reference, $titles[$action], $action === 'end' ? 'No new occurrences. Confirmed transactions stay.' : ''));
    }

    public function destroy(Request $request, RecurringManager $recurring, string $reference): RedirectResponse
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'delete');

        return $this->attempt(fn () => $recurring->delete($request->user(), $rule),
            fn () => $this->done('workspace.recurring.index', [], 'Moved to the Recycle Bin', 'Transactions it created stay in Transactions.'));
    }

    public function restore(Request $request, RecurringManager $recurring, string $reference): RedirectResponse
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $recurring->restore($request->user(), $rule), fn () => $this->done('workspace.recurring.show', $rule->reference, 'Recurring transaction restored'));
    }

    public function forceDelete(Request $request, RecurringManager $recurring, string $reference): RedirectResponse
    {
        $rule = $this->owned($request, RecurringRule::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $recurring->forceDelete($request->user(), $rule),
            fn () => $this->done('workspace.recurring.index', ['view' => 'deleted'], 'Deleted permanently', 'Transactions it created stay in Transactions.'));
    }

    /** Occurrences waiting for the user, oldest first. */
    private function pending(string $userId): Collection
    {
        return DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')
            ->where('o.user_id', $userId)->whereNull('o.deleted_at')->whereNull('r.deleted_at')->where('o.status', 'pending_confirmation')
            ->orderBy('o.due_date')->limit(50)->get(['o.id', 'o.due_date', 'r.name', 'r.reference', 'r.txn_type', 'r.amount']);
    }

    /**
     * Projected dates of active rules in the next $days days (a forecast; never counted anywhere).
     *
     * @return list<array{date: string, name: string, reference: string, type: string, amount: string}>
     */
    private function upcoming($user, string $today, int $days): array
    {
        $to = Clock::addDays($today, $days);
        $items = [];
        foreach (RecurringRule::query()->ownedBy($user)->where('status', 'active')->whereNotNull('next_due_date')->get() as $rule) {
            $end = $rule->end_date && $rule->end_date->format('Y-m-d') < $to ? $rule->end_date->format('Y-m-d') : $to;
            foreach (Recurrence::between($rule->start_date->format('Y-m-d'), $rule->frequency, (int) $rule->interval, max($today, $rule->next_due_date->format('Y-m-d')), $end, 10) as $date) {
                $items[] = ['date' => $date, 'name' => $rule->name, 'reference' => $rule->reference, 'type' => $rule->txn_type, 'amount' => (string) $rule->amount];
            }
        }
        usort($items, fn ($a, $b) => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);

        return array_slice($items, 0, 30);
    }

    /** Names of what a rule uses, for display. @return array<string, ?string> */
    private function labels(RecurringRule $rule): array
    {
        $name = fn (string $table, ?string $id) => $id ? DB::table($table)->where('id', $id)->value('name') : null;

        return [
            'from' => $name('accounts', $rule->source_account_id) ?? $name('cards', $rule->source_card_id),
            'to' => $name('accounts', $rule->destination_account_id) ?? $name('cards', $rule->destination_card_id),
            'category' => $name('categories', $rule->category_id),
            'contact' => $name('contacts', $rule->contact_id),
            'frequency' => ($rule->interval > 1 ? 'Every '.$rule->interval.' '.['daily' => 'days', 'weekly' => 'weeks', 'monthly' => 'months', 'quarterly' => 'quarters', 'yearly' => 'years'][$rule->frequency] : Recurrence::RULE_FREQUENCIES[$rule->frequency]),
        ];
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, ?RecurringRule $rule): array
    {
        $user = $request->user();

        return [
            'rule' => $rule,
            'holdings' => $this->holdingOptions($user, true, [$rule?->source_account_id, $rule?->source_card_id]),
            'destinations' => $this->holdingOptions($user, true, [$rule?->destination_account_id, $rule?->destination_card_id], ['credit', 'prepaid']),
            'incomeCategories' => $this->categoryOptionsOf($user, 'income', $rule?->category_id),
            'expenseCategories' => $this->categoryOptionsOf($user, 'expense', $rule?->category_id),
            'contacts' => $this->contactOptions($user, $rule?->contact_id),
            'methods' => $this->paymentMethodOptions($rule?->payment_method_id),
            'today' => Clock::today((string) $user->getKey()),
        ];
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'txn_type' => $creating ? ['required', Rule::in(array_keys(RecurringManager::TYPES))] : ['prohibited'],
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'holding' => ['nullable', 'string', 'max:40'], 'from' => ['nullable', 'string', 'max:40'], 'to' => ['nullable', 'string', 'max:40'],
            'category_id' => ['nullable', 'string', 'max:26'], 'contact_id' => ['nullable', 'string', 'max:26'], 'payment_method_id' => ['nullable', 'string', 'max:26'],
            'description' => ['nullable', 'string', 'max:255'],
            'frequency' => ['required', Rule::in(array_keys(Recurrence::RULE_FREQUENCIES))],
            'interval' => ['required', 'integer', 'between:1,366'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['amount.regex' => 'Enter the usual amount, with at most two decimals.', 'end_date.after_or_equal' => 'The end date cannot be before the first date.'];
    }
}
