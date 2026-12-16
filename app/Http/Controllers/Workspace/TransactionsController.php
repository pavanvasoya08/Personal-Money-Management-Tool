<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\PeriodTotals;
use App\Services\Finance\PossibleDuplicate;
use App\Services\Finance\ReconciliationStatus;
use App\Services\Finance\TransactionManager;
use App\Services\Finance\TransactionTypeRules;
use App\Services\Obligations\ObligationLinks;
use App\Services\Planning\BudgetFigures;
use App\Services\Planning\PeriodCalculator;
use App\Support\MoneyInput;
use App\Support\UserTime;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Income, expense, transfer and refund transactions (TXN), permission transactions.*: splits, refunds,
 * duplicate warnings and correction history (Phase 7) are part of the same module and keys.
 */
class TransactionsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request, PeriodTotals $totals): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $sorts = ['date' => 'occurred_at', 'amount' => 'amount', 'reference' => 'reference'];
        $sort = array_key_exists((string) $request->query('sort'), $sorts) ? (string) $request->query('sort') : 'date';
        $dir = $request->has('sort') ? ($request->query('dir') === 'asc' ? 'asc' : 'desc') : 'desc';

        $query = ($bin ? Transaction::onlyTrashed() : Transaction::query())->ownedBy($user)->with(self::relations());
        $filters = $this->applyFilters($request, $user, $query);
        $transactions = $query->orderBy($sorts[$sort], $dir)->orderBy('id', $dir)->paginate($this->perPage($request))->withQueryString();

        // Summary period (Financial year management, D-13): this month, quarter, financial year or calendar year.
        $summary = array_key_exists((string) $request->query('summary'), self::SUMMARY_PERIODS) ? (string) $request->query('summary') : 'month';
        $month = $this->summaryPeriod($user, $summary);

        return view('workspace.transactions.index', [
            'summary' => $summary,
            'transactions' => $transactions,
            'bin' => $bin,
            'filters' => $filters,
            'activeFilters' => count(array_filter($filters, fn ($v) => $v !== null && $v !== '')),
            'month' => $month,
            'totals' => $totals->forPeriod($user, $month['from'], $month['to']),
        ] + $this->filterOptions($user));
    }

    public function show(Request $request, TransactionManager $transactions, ReconciliationStatus $reconciled, string $reference): View
    {
        $transaction = $this->owned($request, Transaction::class, $reference);
        $transaction->load(self::relations() + [
            'refundOf' => fn ($q) => $q->withTrashed(),
            'refunds' => fn ($q) => $q->withTrashed()->orderBy('occurred_at'),
        ]);

        return view('workspace.transactions.show', [
            'transaction' => $transaction,
            'refundState' => $transaction->type->value === 'expense' ? $transactions->refundState($transaction) : null,
            'corrections' => DB::table('transaction_corrections')->where('user_id', $request->user()->getKey())
                ->where('transaction_id', $transaction->getKey())->orderByDesc('created_at')->orderByDesc('id')->get(),
            'reconciled' => $reconciled->of($request->user(), $transaction),
        ]);
    }

    public function create(Request $request, TransactionManager $transactions): View
    {
        $user = $request->user();
        $tz = $this->tz($user);
        $now = (new DateTimeImmutable('now', new DateTimeZone($tz)))->format('Y-m-d\TH:i');

        // A refund starts from the expense it refunds (TXN-… in ?refund_of).
        if (is_string($request->query('refund_of'))) {
            $original = $this->owned($request, Transaction::class, $request->query('refund_of'));
            abort_unless($original->type->value === 'expense' && $original->status->value === 'completed', 404);
            $original->load(self::relations());
            $state = $transactions->refundState($original);

            return view('workspace.transactions.form', [
                'transaction' => null,
                'original' => $original,
                'refundState' => $state,
                'values' => [
                    'type' => 'refund', 'status' => 'completed', 'occurred_at' => max($now, UserTime::toLocal($original->occurred_at, $tz)->format('Y-m-d\TH:i')),
                    'holding' => $this->holdingValue($original), 'amount' => $state['refundable'], 'contact_id' => $original->contact_id,
                    'payment_method_id' => $original->payment_method_id, 'description' => 'Refund: '.($original->description ?: $original->reference),
                    'split' => false, 'splits' => [],
                ],
            ] + $this->formOptions($user, null));
        }

        $type = in_array($request->query('type'), TransactionTypeRules::PHASE_TYPES, true) ? (string) $request->query('type') : 'expense';
        $holding = is_string($request->query('holding')) ? $request->query('holding') : null;

        return view('workspace.transactions.form', [
            'transaction' => null,
            'original' => null,
            'values' => [
                'type' => $type, 'status' => 'completed', 'occurred_at' => $now,
                'holding' => $type !== 'transfer' ? $holding : null, 'from' => $type === 'transfer' ? $holding : null,
                'split' => false, 'splits' => [],
            ],
        ] + $this->formOptions($user, null));
    }

    public function store(Request $request, TransactionManager $transactions): RedirectResponse
    {
        $this->cleanTransactionAmounts($request);
        $data = $request->validate($this->rules(), $this->messages());

        try {
            return $this->attempt(fn () => $transactions->create($request->user(), $data), function (Transaction $transaction) use ($request) {
                $title = ucfirst($transaction->type->value).' saved';
                if ($transaction->type->value === 'refund') {
                    return $this->done('workspace.transactions.show', $transaction->reference, $title, $transaction->reference.' was saved against the expense.');
                }
                if ($request->input('after') === 'another') {
                    return $this->done('workspace.transactions.create', ['type' => $transaction->type->value], $title, $transaction->reference.' was saved. Add the next one.');
                }

                return $this->done('workspace.transactions.show', $transaction->reference, $title, $transaction->reference.' was saved.');
            });
        } catch (PossibleDuplicate $e) {
            // A warning, never a block: the form shows the matches and offers "Save anyway".
            return back()->withInput()->with('duplicates', $e->matches);
        }
    }

    public function edit(Request $request, TransactionManager $transactions, ReconciliationStatus $reconciled, string $reference): View|RedirectResponse
    {
        $user = $request->user();
        $transaction = $this->owned($request, Transaction::class, $reference, 'update');
        if (($owner = ObligationLinks::ownerOf($transaction)) !== null) {
            return $this->done('workspace.transactions.show', $transaction->reference, 'Change it from '.$owner, 'This entry belongs to '.$owner.'.', 'warning');
        }
        $values = [
            'type' => $transaction->type->value, 'status' => $transaction->status->value,
            'occurred_at' => UserTime::toLocal($transaction->occurred_at, $this->tz($user))->format('Y-m-d\TH:i'),
            'holding' => null, 'from' => null, 'to' => null,
            'split' => (bool) $transaction->is_split,
            'splits' => $transaction->is_split ? DB::table('transaction_splits')->where('user_id', $user->getKey())->where('transaction_id', $transaction->getKey())
                ->orderBy('created_at')->orderBy('id')->get(['category_id', 'amount', 'note'])->map(fn ($s) => (array) $s)->all() : [],
        ];
        if ($transaction->type->value === 'transfer') {
            $values['from'] = 'account:'.$transaction->source_account_id;
            $values['to'] = $transaction->destination_account_id ? 'account:'.$transaction->destination_account_id : 'card:'.$transaction->destination_card_id;
        } else {
            $values['holding'] = $this->holdingValue($transaction);
        }
        $original = null;
        $refundState = null;
        if ($transaction->type->value === 'refund') {
            $original = Transaction::withTrashed()->ownedBy($user)->with(self::relations())->findOrFail($transaction->refund_of_transaction_id);
            $refundState = $transactions->refundState($original);
        }

        return view('workspace.transactions.form', [
            'transaction' => $transaction, 'values' => $values, 'original' => $original, 'refundState' => $refundState,
            'reconciled' => $reconciled->of($user, $transaction),
        ] + $this->formOptions($user, $transaction));
    }

    public function update(Request $request, TransactionManager $transactions, string $reference): RedirectResponse
    {
        $transaction = $this->owned($request, Transaction::class, $reference, 'update');
        $this->cleanTransactionAmounts($request);
        $data = $request->validate($this->rules(), $this->messages());

        return $this->attempt(fn () => $transactions->update($request->user(), $transaction, $data),
            fn (Transaction $transaction) => $this->done('workspace.transactions.show', $transaction->reference, 'Transaction updated', 'Balances were recalculated.'));
    }

    public function destroy(Request $request, TransactionManager $transactions, string $reference): RedirectResponse
    {
        $transaction = $this->owned($request, Transaction::class, $reference, 'delete');

        return $this->attempt(fn () => $transactions->delete($request->user(), $transaction),
            fn () => $this->done('workspace.transactions.index', [], 'Moved to the Recycle Bin', $transaction->reference.' no longer counts in balances. You can restore it from the Recycle Bin view.'));
    }

    public function restore(Request $request, TransactionManager $transactions, string $reference): RedirectResponse
    {
        $transaction = $this->owned($request, Transaction::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $transactions->restore($request->user(), $transaction),
            fn () => $this->done('workspace.transactions.show', $transaction->reference, 'Transaction restored', 'It counts in balances again.'));
    }

    public function forceDelete(Request $request, TransactionManager $transactions, string $reference): RedirectResponse
    {
        $transaction = $this->owned($request, Transaction::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $transactions->forceDelete($request->user(), $transaction),
            fn () => $this->done('workspace.transactions.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** Relations every transaction row shows; deleted accounts, cards and contacts still display. @return array<string|int, mixed> */
    public static function relations(): array
    {
        return [
            'category.parent', 'paymentMethod', 'splits.category.parent',
            'contact' => fn ($q) => $q->withTrashed(),
            'sourceAccount' => fn ($q) => $q->withTrashed(), 'destinationAccount' => fn ($q) => $q->withTrashed(),
            'sourceCard' => fn ($q) => $q->withTrashed(), 'debitCard' => fn ($q) => $q->withTrashed(), 'destinationCard' => fn ($q) => $q->withTrashed(),
        ];
    }

    /** Apply the list filters; returns the values in use, for the filter drawer. @return array<string, mixed> */
    private function applyFilters(Request $request, User $user, Builder $query): array
    {
        $tz = $this->tz($user);
        $date = fn (string $key) => is_string($request->query($key)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query($key)) ? $request->query($key) : null;
        $amount = fn (string $key) => ($v = MoneyInput::clean($request->query($key))) !== null && preg_match('/^\d{1,13}(\.\d{1,2})?$/', $v) ? $v : null;
        $id = fn (string $key) => is_string($request->query($key)) && preg_match('/^[0-9A-Za-z]{26}$/', $request->query($key)) ? $request->query($key) : null;

        $filters = [
            'q' => is_string($request->query('q')) && trim($request->query('q')) !== '' ? trim($request->query('q')) : null,
            'type' => in_array($request->query('type'), TransactionTypeRules::LIST_TYPES, true) ? $request->query('type') : null,
            'status' => array_key_exists((string) $request->query('status'), TransactionTypeRules::STATUSES) ? $request->query('status') : null,
            'holding' => is_string($request->query('holding')) && preg_match('/^(account|card):[0-9A-Za-z]{26}$/', $request->query('holding')) ? $request->query('holding') : null,
            'category' => $id('category'),
            'contact' => $id('contact'),
            'method' => $id('method'),
            'from' => $date('from'),
            'to' => $date('to'),
            'min' => $amount('min'),
            'max' => $amount('max'),
        ];

        $query
            ->when($filters['q'], fn ($q, $term) => $q->where(fn ($w) => $w->where('reference', 'like', $this->like($term))->orWhere('description', 'like', $this->like($term))->orWhere('notes', 'like', $this->like($term))))
            ->when($filters['type'], fn ($q, $type) => $q->where('type', $type))
            ->when($filters['status'], fn ($q, $status) => $q->where('status', $status))
            ->when($filters['holding'], function ($q, $holding): void {
                [$kind, $holdingId] = explode(':', $holding, 2);
                $kind === 'account'
                    ? $q->where(fn ($w) => $w->where('source_account_id', $holdingId)->orWhere('destination_account_id', $holdingId))
                    : $q->where(fn ($w) => $w->where('source_card_id', $holdingId)->orWhere('destination_card_id', $holdingId)->orWhere('debit_card_id', $holdingId));
            })
            // A main category also matches its subcategories, and a split matches through its parts.
            ->when($filters['category'], function ($q, $category) use ($user): void {
                $ids = Category::withTrashed()->ownedBy($user)->where('parent_id', $category)->pluck('id')->push($category)->all();
                $q->where(fn ($w) => $w->whereIn('category_id', $ids)
                    ->orWhereIn('id', DB::table('transaction_splits')->where('user_id', $user->getKey())->whereIn('category_id', $ids)->select('transaction_id')));
            })
            ->when($filters['contact'], fn ($q, $contact) => $q->where('contact_id', $contact))
            ->when($filters['method'], fn ($q, $method) => $q->where('payment_method_id', $method))
            ->when($filters['from'], fn ($q, $from) => $q->where('occurred_at', '>=', UserTime::localDayStartUtc($from, $tz)->format('Y-m-d H:i:s')))
            ->when($filters['to'], fn ($q, $to) => $q->where('occurred_at', '<', UserTime::localDayStartUtc((new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d'), $tz)->format('Y-m-d H:i:s')))
            ->when($filters['min'], fn ($q, $min) => $q->where('amount', '>=', $min))
            ->when($filters['max'], fn ($q, $max) => $q->where('amount', '<=', $max));

        return $filters;
    }

    /** @return array<string, mixed> */
    private function filterOptions(User $user): array
    {
        return [
            'holdingOptions' => $this->holdingGroups($user, null, includeInactive: true),
            'categoryOptions' => $this->categoryOptions($user, null, includeArchived: true),
            'contactOptions' => Contact::query()->ownedBy($user)->orderBy('name')->pluck('name', 'id')->all(),
            'methodOptions' => PaymentMethod::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function formOptions(User $user, ?Transaction $transaction): array
    {
        return [
            'holdingGroups' => $this->holdingGroups($user, $transaction, includeInactive: false),
            'categoryOptions' => $this->categoryOptions($user, $transaction?->category_id, includeArchived: false),
            'contactOptions' => Contact::withTrashed()->ownedBy($user)
                ->where(fn ($q) => $q->whereNull('deleted_at')->when($transaction?->contact_id, fn ($w, $id) => $w->orWhere('id', $id)))
                ->orderBy('name')->get()->mapWithKeys(fn (Contact $c) => [$c->id => $c->name.($c->trashed() ? ' (in Recycle Bin)' : '')])->all(),
            'methodOptions' => PaymentMethod::query()->where(fn ($q) => $q->where('is_active', true)->when($transaction?->payment_method_id, fn ($w, $id) => $w->orWhere('id', $id)))
                ->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all(),
            'hasHoldings' => Account::query()->ownedBy($user)->where('status', 'active')->exists(),
        ];
    }

    /**
     * Accounts and cards for "Paid from / received in", "From" and "To" selects. Each option carries data-kind
     * (account, credit, debit, prepaid) so the form can offer only what fits the type; the server checks again.
     *
     * @return array<string, list<array{value: string, label: string, kind: string}>>
     */
    private function holdingGroups(User $user, ?Transaction $transaction, bool $includeInactive): array
    {
        $keep = array_filter([$transaction?->source_account_id, $transaction?->destination_account_id, $transaction?->source_card_id, $transaction?->debit_card_id, $transaction?->destination_card_id]);

        $accounts = Account::query()->ownedBy($user)
            ->when(! $includeInactive, fn ($q) => $q->where(fn ($w) => $w->where('status', 'active')->orWhereIn('id', $keep)))
            ->orderByRaw("FIELD(account_type, 'bank', 'cash')")->orderBy('name')->get()
            ->map(fn (Account $a) => ['value' => 'account:'.$a->id, 'kind' => 'account',
                'label' => $a->name.($a->account_number_last4 ? ' ••'.$a->account_number_last4 : '').($a->status === 'closed' ? ' (closed)' : '')])->all();
        $cards = Card::query()->ownedBy($user)
            ->when(! $includeInactive, fn ($q) => $q->where(fn ($w) => $w->where('status', 'active')->orWhereIn('id', $keep)))
            ->orderByRaw("FIELD(card_type, 'credit', 'debit', 'prepaid')")->orderBy('name')->get()
            ->map(fn (Card $c) => ['value' => 'card:'.$c->id, 'kind' => $c->card_type,
                'label' => $c->name.($c->card_last4 ? ' ••'.$c->card_last4 : '').' · '.ucfirst($c->card_type).($c->status !== 'active' ? ' ('.$c->status.')' : '')])->all();

        return ['Accounts' => $accounts, 'Cards' => $cards];
    }

    /**
     * Categories as indented options with data-kind. Archived ones only when filtering or already chosen.
     *
     * @return list<array{value: string, label: string, kind: string}>
     */
    private function categoryOptions(User $user, ?string $keepId, bool $includeArchived): array
    {
        $all = Category::query()->ownedBy($user)
            ->when(! $includeArchived, fn ($q) => $q->where(fn ($w) => $w->where('is_archived', false)->when($keepId, fn ($x) => $x->orWhere('id', $keepId))))
            ->orderBy('kind')->orderBy('sort_order')->orderBy('name')->get();
        $options = [];
        foreach ($all->whereNull('parent_id') as $parent) {
            $options[] = ['value' => $parent->id, 'kind' => $parent->kind, 'label' => $parent->name.($parent->is_archived ? ' (archived)' : '')];
            foreach ($all->where('parent_id', $parent->id) as $child) {
                $options[] = ['value' => $child->id, 'kind' => $child->kind, 'label' => '— '.$child->name.($child->is_archived ? ' (archived)' : '')];
            }
        }
        // A chosen subcategory whose parent is archived (and so not listed) still appears.
        foreach ($all->whereNotNull('parent_id')->whereNotIn('parent_id', $all->whereNull('parent_id')->modelKeys()) as $orphan) {
            $options[] = ['value' => $orphan->id, 'kind' => $orphan->kind, 'label' => $orphan->name.($orphan->is_archived ? ' (archived)' : '')];
        }

        return $options;
    }

    public const SUMMARY_PERIODS = ['month' => 'This month', 'quarter' => 'This quarter', 'fy' => 'This financial year', 'year' => 'This calendar year'];

    /** @return array{from: string, to: string, label: string} */
    private function summaryPeriod(User $user, string $summary): array
    {
        $periods = app(PeriodCalculator::class);
        $figures = app(BudgetFigures::class);
        $today = $figures->today((string) $user->getKey());
        $type = ['month' => 'monthly', 'quarter' => 'quarterly', 'fy' => 'financial_year', 'year' => 'yearly'][$summary];
        $period = $periods->containing($type, $today, $figures->fyStart((string) $user->getKey()));

        return ['from' => $period->start, 'to' => $period->end, 'label' => $period->label];
    }

    /** The form value of an income, expense or refund's account or card (a debit card spend shows the card). */
    private function holdingValue(Transaction $transaction): string
    {
        return match (true) {
            (bool) $transaction->debit_card_id => 'card:'.$transaction->debit_card_id,
            (bool) $transaction->source_card_id => 'card:'.$transaction->source_card_id,
            default => 'account:'.$transaction->source_account_id,
        };
    }

    /** Strip ₹, grouping commas and spaces from the amount and each split amount. */
    private function cleanTransactionAmounts(Request $request): void
    {
        $this->cleanAmounts($request, ['amount']);
        if (is_array($request->input('splits'))) {
            $request->merge(['splits' => array_map(fn ($row) => is_array($row)
                ? ['amount' => MoneyInput::clean($row['amount'] ?? null)] + $row
                : $row, $request->input('splits'))]);
        }
    }

    private function tz(User $user): string
    {
        return (string) (DB::table('user_settings')->where('user_id', $user->getKey())->value('timezone') ?: config('pmm.default_user_timezone'));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'type' => ['required', Rule::in([...TransactionTypeRules::PHASE_TYPES, 'refund'])],
            'refund_of' => ['nullable', 'required_if:type,refund', 'string', 'max:20'],
            'split' => ['nullable', 'boolean'],
            'splits' => ['nullable', 'array', 'max:40'],
            'splits.*.category_id' => ['nullable', 'string', 'max:26'],
            'splits.*.amount' => ['nullable', 'string', 'max:20'],
            'splits.*.note' => ['nullable', 'string', 'max:255'],
            'confirm_duplicate' => ['nullable', 'boolean'],
            'status' => ['required', Rule::in(array_keys(TransactionTypeRules::STATUSES))],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:1900-01-01', 'before_or_equal:2999-12-31'],
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'holding' => ['nullable', 'required_unless:type,transfer', 'string', 'max:40'],
            'from' => ['nullable', 'required_if:type,transfer', 'string', 'max:40'],
            'to' => ['nullable', 'required_if:type,transfer', 'string', 'max:40'],
            'category_id' => ['nullable', Rule::requiredIf(fn () => in_array(request('type'), ['income', 'expense'], true) && ! request()->boolean('split')), 'string', 'size:26'],
            'contact_id' => ['nullable', 'string', 'size:26'],
            'payment_method_id' => ['nullable', 'string', 'size:26'],
            'description' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount.',
            'amount.regex' => 'Enter an amount greater than zero, with at most two decimals (for example 1250 or 1250.50).',
            'occurred_at.required' => 'Enter when it happened.',
            'occurred_at.date_format' => 'Enter a valid date and time.',
            'holding.required_unless' => 'Choose the account or card.',
            'from.required_if' => 'Choose the account the money leaves.',
            'to.required_if' => 'Choose where the money goes.',
            'category_id.required' => 'Choose a category, or split the amount across categories.',
            'refund_of.required_if' => 'A refund is recorded from the expense it refunds.',
        ];
    }
}
