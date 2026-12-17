<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Account;
use App\Models\BankInstitution;
use App\Models\Transaction;
use App\Services\Finance\AccountManager;
use App\Services\Finance\PeriodTotals;
use App\Support\MoneyInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Bank and cash accounts (ACC), permission accounts.*. */
class AccountsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $sorts = ['name' => 'name', 'balance' => 'current_balance', 'reference' => 'reference'];
        $sort = array_key_exists((string) $request->query('sort'), $sorts) ? (string) $request->query('sort') : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $accounts = ($bin ? Account::onlyTrashed() : Account::query())->ownedBy($user)->with('bankInstitution')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->when(in_array($request->query('type'), ['bank', 'cash'], true), fn ($q) => $q->where('account_type', $request->query('type')))
            ->when(in_array($request->query('status'), ['active', 'closed'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy($sorts[$sort], $dir)->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();

        // KPI figures: sums by MariaDB over DECIMAL, never floats. A closed account keeps counting its balance.
        $kpi = DB::table('accounts')->where('user_id', $user->getKey())->whereNull('deleted_at')->selectRaw(
            "COALESCE(SUM(CASE WHEN account_type = 'bank' THEN current_balance END), 0) AS bank, "
            ."COALESCE(SUM(CASE WHEN account_type = 'cash' THEN current_balance END), 0) AS cash, "
            .'COALESCE(SUM(current_balance), 0) AS total, COUNT(*) AS n_total, '
            ."SUM(CASE WHEN account_type = 'bank' THEN 1 ELSE 0 END) AS n_bank, SUM(CASE WHEN account_type = 'cash' THEN 1 ELSE 0 END) AS n_cash"
        )->first();

        return view('workspace.accounts.index', ['accounts' => $accounts, 'bin' => $bin, 'kpi' => $kpi]);
    }

    public function show(Request $request, PeriodTotals $totals, string $reference): View
    {
        $account = $this->owned($request, Account::class, $reference);
        $account->load('bankInstitution');
        $month = $totals->currentMonth($request->user());
        $recent = Transaction::query()->ownedBy($request->user())
            ->where(fn ($q) => $q->where('source_account_id', $account->getKey())->orWhere('destination_account_id', $account->getKey()))
            ->with(TransactionsController::relations())
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(10)->get();
        $debitCards = DB::table('cards')->where('user_id', $request->user()->getKey())->whereNull('deleted_at')->where('linked_account_id', $account->getKey())->orderBy('name')->get(['reference', 'name', 'card_last4', 'status']);

        return view('workspace.accounts.show', [
            'account' => $account,
            'month' => $month,
            'totals' => $totals->forPeriod($request->user(), $month['from'], $month['to'], (string) $account->getKey()),
            'recent' => $recent,
            'debitCards' => $debitCards,
        ]);
    }

    public function create(Request $request): View
    {
        return view('workspace.accounts.form', ['account' => null, 'banks' => $this->banks($request), 'type' => $request->query('type') === 'cash' ? 'cash' : 'bank']);
    }

    public function store(Request $request, AccountManager $accounts): RedirectResponse
    {
        $this->cleanAmounts($request, ['opening_balance']);
        $data = $request->validate($this->rules(true), $this->messages());

        return $this->attempt(fn () => $accounts->create($request->user(), $data),
            fn (Account $account) => $this->done('workspace.accounts.show', $account->reference, 'Account added', $account->name.' ('.$account->reference.') is ready.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $account = $this->owned($request, Account::class, $reference, 'update');

        return view('workspace.accounts.form', ['account' => $account, 'banks' => $this->banks($request), 'type' => $account->account_type]);
    }

    public function update(Request $request, AccountManager $accounts, string $reference): RedirectResponse
    {
        $account = $this->owned($request, Account::class, $reference, 'update');
        $this->cleanAmounts($request, ['opening_balance']);
        $request->merge(['account_type' => $account->account_type]);
        $data = $request->validate($this->rules(false), $this->messages());

        return $this->attempt(fn () => $accounts->update($request->user(), $account, $data),
            fn (Account $account) => $this->done('workspace.accounts.show', $account->reference, 'Account updated'));
    }

    public function destroy(Request $request, AccountManager $accounts, string $reference): RedirectResponse
    {
        $account = $this->owned($request, Account::class, $reference, 'delete');

        return $this->attempt(fn () => $accounts->delete($request->user(), $account),
            fn () => $this->done('workspace.accounts.index', [], 'Moved to the Recycle Bin', $account->name.' can be restored from the Recycle Bin view.'));
    }

    public function restore(Request $request, AccountManager $accounts, string $reference): RedirectResponse
    {
        $account = $this->owned($request, Account::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $accounts->restore($request->user(), $account),
            fn () => $this->done('workspace.accounts.show', $account->reference, 'Account restored'));
    }

    public function forceDelete(Request $request, AccountManager $accounts, string $reference): RedirectResponse
    {
        $account = $this->owned($request, Account::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $accounts->forceDelete($request->user(), $account),
            fn () => $this->done('workspace.accounts.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** @return array<string, string> */
    private function banks(Request $request): array
    {
        return BankInstitution::query()->ownedBy($request->user())->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'account_type' => ['required', Rule::in(array_keys(AccountManager::TYPES))],
            'name' => ['required', 'string', 'max:150'],
            'bank_institution_id' => ['nullable', 'required_if:account_type,bank', 'string', 'size:26'],
            'bank_account_subtype' => ['nullable', 'required_if:account_type,bank', Rule::in(array_keys(AccountManager::SUBTYPES))],
            'account_number_last4' => ['nullable', 'digits:4'],
            'opening_balance' => ['required', 'regex:'.MoneyInput::SIGNED],
            'opening_balance_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2999-12-31'],
            'include_in_net_worth' => ['nullable', 'boolean'],
            'status' => [$creating ? 'nullable' : 'required', Rule::in(array_keys(AccountManager::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'bank_institution_id.required_if' => 'Choose the bank. Add it under Banks first if it is not listed.',
            'account_number_last4.digits' => 'Enter only the last 4 digits of the account number — never the full number.',
            'opening_balance.regex' => 'Enter an amount such as 25000 or 25000.50 (a minus sign for an overdrawn account).',
            'opening_balance_date.required' => 'Enter the date of the opening balance. Earlier transactions cannot be recorded for this account.',
        ];
    }
}
