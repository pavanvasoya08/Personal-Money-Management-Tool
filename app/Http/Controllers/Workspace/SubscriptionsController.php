<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Http\Controllers\Workspace\Concerns\ObligationOptions;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\Clock;
use App\Services\Obligations\SubscriptionLedger;
use App\Services\Obligations\SubscriptionManager;
use App\Support\Money;
use App\Support\MoneyInput;
use App\Support\Recurrence;
use App\Support\UserTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Subscriptions (SUB), permission subscriptions.*: overview, charges, payments, pause, resume and cancel. */
class SubscriptionsController extends Controller
{
    use HandlesFinanceRecords, ObligationOptions;

    public function index(Request $request, PeriodTotals $periods): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $status = array_key_exists((string) $request->query('status'), SubscriptionManager::STATUSES) ? (string) $request->query('status') : null;
        $list = ($bin ? Subscription::onlyTrashed() : Subscription::query())->ownedBy($user)
            ->with(['category' => fn ($q) => $q->withTrashed(), 'contact' => fn ($q) => $q->withTrashed()])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("FIELD(status, 'active', 'paused', 'cancelled')")->orderBy('next_renewal_date')->orderBy('name')
            ->paginate($this->perPage($request))->withQueryString();

        $today = Clock::today((string) $user->getKey());
        $month = $periods->currentMonth($user);
        $all = Subscription::query()->ownedBy($user)->get(['id', 'status', 'amount', 'billing_cycle', 'cycle_days', 'next_renewal_date', 'name', 'reference']);
        $monthly = '0.00';
        foreach ($all->where('status', 'active') as $s) {
            $monthly = Money::add($monthly, SubscriptionLedger::monthlyCost((string) $s->amount, $s->billing_cycle, $s->cycle_days));
        }
        $open = DB::table('subscription_charges')->where('user_id', $user->getKey())->whereNull('deleted_at')->whereIn('status', SubscriptionLedger::OPEN)
            ->selectRaw("COUNT(*) AS n, SUM(status = 'overdue' OR (status = 'partially_paid' AND period_start < ?)) AS overdue", [$today])->first();

        return view('workspace.subscriptions.index', [
            'subscriptions' => $list, 'bin' => $bin, 'status' => $status,
            'summary' => [
                'active' => $all->where('status', 'active')->count(), 'paused' => $all->where('status', 'paused')->count(), 'cancelled' => $all->where('status', 'cancelled')->count(),
                'monthly' => $monthly, 'yearly' => Money::fromPaise(Money::paise($monthly) * 12),
                'paid_month' => $this->paidBetween((string) $user->getKey(), $month['from'], $month['to']), 'month_label' => $month['label'],
                'open' => (int) $open->n, 'overdue' => (int) $open->overdue,
            ],
            'upcoming' => $all->where('status', 'active')->filter(fn ($s) => $s->next_renewal_date->format('Y-m-d') <= Clock::addDays($today, 30))->sortBy('next_renewal_date')->values(),
            'today' => $today,
            'recent' => DB::table('obligation_payments as op')->join('transactions as t', 't.id', '=', 'op.transaction_id')
                ->join('subscription_charges as c', 'c.id', '=', 'op.subscription_charge_id')->join('subscriptions as s', 's.id', '=', 'c.subscription_id')
                ->where('op.user_id', $user->getKey())->whereNull('op.deleted_at')->whereNull('t.deleted_at')->where('t.status', 'completed')
                ->orderByDesc('t.occurred_at')->limit(5)->get(['t.reference', 't.occurred_at', 'op.amount_applied', 's.name', 's.reference as subscription']),
        ]);
    }

    public function show(Request $request, string $reference): View
    {
        $subscription = $this->owned($request, Subscription::class, $reference);
        $subscription->load(['category' => fn ($q) => $q->withTrashed(), 'contact' => fn ($q) => $q->withTrashed(), 'paymentAccount' => fn ($q) => $q->withTrashed(), 'paymentCard' => fn ($q) => $q->withTrashed()]);
        $user = $request->user();
        $charges = SubscriptionCharge::query()->ownedBy($user)->where('subscription_id', $subscription->getKey())->orderByDesc('period_start')->get();
        $payments = DB::table('obligation_payments as op')->join('transactions as t', 't.id', '=', 'op.transaction_id')
            ->where('op.user_id', $user->getKey())->whereIn('op.subscription_charge_id', $charges->modelKeys())->whereNull('op.deleted_at')->whereNull('t.deleted_at')
            ->orderBy('t.occurred_at')->get(['op.subscription_charge_id', 't.reference', 't.occurred_at', 't.status', 'op.amount_applied'])->groupBy('subscription_charge_id');
        $default = $subscription->payment_card_id ? 'card:'.$subscription->payment_card_id : ($subscription->payment_account_id ? 'account:'.$subscription->payment_account_id : null);

        return view('workspace.subscriptions.show', [
            'subscription' => $subscription, 'charges' => $charges, 'payments' => $payments,
            'open' => $charges->whereIn('status', SubscriptionLedger::OPEN)->sortBy('period_start')->values(),
            'paidTotal' => $payments->flatten(1)->where('status', 'completed')->reduce(fn ($sum, $p) => Money::add($sum, (string) $p->amount_applied), '0.00'),
            'monthly' => SubscriptionLedger::monthlyCost((string) $subscription->amount, $subscription->billing_cycle, $subscription->cycle_days),
            'holdings' => $this->holdingOptions($user, true, [$subscription->payment_account_id, $subscription->payment_card_id]),
            'categories' => $this->categoryOptionsOf($user, 'expense', $subscription->category_id),
            'defaultHolding' => $default,
            'now' => $this->nowInput($user),
            'today' => Clock::today((string) $user->getKey()),
        ]);
    }

    public function create(Request $request): View
    {
        return view('workspace.subscriptions.form', $this->formData($request, null));
    }

    public function store(Request $request, SubscriptionManager $subscriptions): RedirectResponse
    {
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate($this->rules(), $this->messages());

        return $this->attempt(fn () => $subscriptions->create($request->user(), $data),
            fn (Subscription $s) => $this->done('workspace.subscriptions.show', $s->reference, 'Subscription added', 'Nothing is paid automatically: record each payment when it is charged.'));
    }

    public function edit(Request $request, string $reference): View
    {
        return view('workspace.subscriptions.form', $this->formData($request, $this->owned($request, Subscription::class, $reference, 'update')));
    }

    public function update(Request $request, SubscriptionManager $subscriptions, string $reference): RedirectResponse
    {
        $subscription = $this->owned($request, Subscription::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate($this->rules(), $this->messages());

        return $this->attempt(fn () => $subscriptions->update($request->user(), $subscription, $data),
            fn () => $this->done('workspace.subscriptions.show', $subscription->reference, 'Subscription saved', 'Changes apply to charges opened from now on; payments already recorded stay as they were.'));
    }

    public function pay(Request $request, SubscriptionManager $subscriptions, string $reference): RedirectResponse
    {
        $subscription = $this->owned($request, Subscription::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate([
            'charge' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'holding' => ['required', 'string', 'max:40'],
            'category_id' => ['nullable', 'string', 'max:26'],
            'description' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ], ['amount.regex' => 'Enter an amount greater than zero, with at most two decimals.', 'holding.required' => 'Choose the account or card it was paid from.']);
        $charge = SubscriptionCharge::query()->ownedBy($request->user())->where('subscription_id', $subscription->getKey())->whereKey($data['charge'])->firstOrFail();

        return $this->attemptWithDuplicates(fn () => $subscriptions->pay($request->user(), $subscription, $charge, $data),
            fn ($t) => $this->done('workspace.subscriptions.show', $subscription->reference, 'Payment recorded', $t->reference.' was added to Transactions as an expense.'));
    }

    public function skip(Request $request, SubscriptionManager $subscriptions, string $reference, string $charge): RedirectResponse
    {
        $subscription = $this->owned($request, Subscription::class, $reference, 'update');
        $row = SubscriptionCharge::query()->ownedBy($request->user())->where('subscription_id', $subscription->getKey())->whereKey($charge)->firstOrFail();

        return $this->attempt(fn () => $subscriptions->skip($request->user(), $subscription, $row),
            fn () => $this->done('workspace.subscriptions.show', $subscription->reference, 'Renewal skipped', 'Nothing was recorded for it.'));
    }

    public function status(Request $request, SubscriptionManager $subscriptions, string $reference, string $action): RedirectResponse
    {
        $subscription = $this->owned($request, Subscription::class, $reference, 'update');
        $data = $request->validate(['next_renewal_date' => ['nullable', 'date_format:Y-m-d']]);
        $titles = ['pause' => 'Subscription paused', 'resume' => 'Subscription resumed', 'cancel' => 'Subscription cancelled'];

        return $this->attempt(fn () => $subscriptions->changeStatus($request->user(), $subscription, $action, $data),
            fn () => $this->done('workspace.subscriptions.show', $subscription->reference, $titles[$action], $action === 'cancel' ? 'Payments already recorded stay as they are; nothing is refunded or reversed.' : ''));
    }

    public function destroy(Request $request, SubscriptionManager $subscriptions, string $reference): RedirectResponse
    {
        $subscription = $this->owned($request, Subscription::class, $reference, 'delete');

        return $this->attempt(fn () => $subscriptions->delete($request->user(), $subscription),
            fn () => $this->done('workspace.subscriptions.index', [], 'Moved to the Recycle Bin', 'Its payments stay in Transactions as ordinary expenses.'));
    }

    public function restore(Request $request, SubscriptionManager $subscriptions, string $reference): RedirectResponse
    {
        $subscription = $this->owned($request, Subscription::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $subscriptions->restore($request->user(), $subscription), fn () => $this->done('workspace.subscriptions.show', $subscription->reference, 'Subscription restored'));
    }

    public function forceDelete(Request $request, SubscriptionManager $subscriptions, string $reference): RedirectResponse
    {
        $subscription = $this->owned($request, Subscription::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $subscriptions->forceDelete($request->user(), $subscription),
            fn () => $this->done('workspace.subscriptions.index', ['view' => 'deleted'], 'Deleted permanently', 'Its payments stay in Transactions.'));
    }

    /** Actual subscription payments (completed, not deleted) in a period of local dates. */
    private function paidBetween(string $userId, string $from, string $to): string
    {
        $tz = Clock::timezone($userId);
        $start = UserTime::localDayStartUtc($from, $tz)->format('Y-m-d H:i:s');
        $end = UserTime::localDayStartUtc(Clock::addDays($to, 1), $tz)->format('Y-m-d H:i:s');

        return Money::normalize((string) DB::table('obligation_payments as op')->join('transactions as t', 't.id', '=', 'op.transaction_id')
            ->where('op.user_id', $userId)->whereNotNull('op.subscription_charge_id')->whereNull('op.deleted_at')->whereNull('t.deleted_at')
            ->where('t.status', 'completed')->where('t.occurred_at', '>=', $start)->where('t.occurred_at', '<', $end)->sum('op.amount_applied'));
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, ?Subscription $subscription): array
    {
        $user = $request->user();

        return [
            'subscription' => $subscription,
            'holdings' => $this->holdingOptions($user, true, [$subscription?->payment_account_id, $subscription?->payment_card_id]),
            'categories' => $this->categoryOptionsOf($user, 'expense', $subscription?->category_id),
            'contacts' => $this->contactOptions($user, $subscription?->contact_id),
            'holding' => $subscription?->payment_card_id ? 'card:'.$subscription->payment_card_id : ($subscription?->payment_account_id ? 'account:'.$subscription->payment_account_id : null),
        ];
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'contact_id' => ['nullable', 'string', 'max:26'],
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'billing_cycle' => ['required', Rule::in(array_keys(Recurrence::BILLING_CYCLES))],
            'cycle_days' => ['nullable', 'required_if:billing_cycle,custom_days', 'integer', 'between:1,3660'],
            'next_renewal_date' => ['required', 'date_format:Y-m-d'],
            'category_id' => ['required', 'string', 'max:26'],
            'holding' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['amount.regex' => 'Enter the price per cycle, with at most two decimals.', 'cycle_days.required_if' => 'Enter the number of days in a cycle.', 'category_id.required' => 'Choose an expense category.'];
    }
}
