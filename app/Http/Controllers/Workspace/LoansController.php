<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Http\Controllers\Workspace\Concerns\ObligationOptions;
use App\Models\Loan;
use App\Services\Obligations\Clock;
use App\Services\Obligations\LoanLedger;
use App\Services\Obligations\LoanManager;
use App\Support\Money;
use App\Support\MoneyInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Money lent and borrowed (LND / BRW), permission loans.*: loans, repayments, write-offs. */
class LoansController extends Controller
{
    use HandlesFinanceRecords, ObligationOptions;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $direction = in_array($request->query('direction'), ['lent', 'borrowed'], true) ? (string) $request->query('direction') : null;
        $status = array_key_exists((string) $request->query('status'), LoanManager::STATUSES) ? (string) $request->query('status') : null;
        $list = ($bin ? Loan::onlyTrashed() : Loan::query())->ownedBy($user)
            ->with(['contact' => fn ($q) => $q->withTrashed()])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('reference', 'like', $this->like((string) $request->query('q')))
                ->orWhereHas('contact', fn ($c) => $c->withTrashed()->where('name', 'like', $this->like((string) $request->query('q'))))))
            ->when($direction, fn ($q, $d) => $q->where('direction', $d))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("FIELD(status, 'open', 'partially_settled', 'settled', 'written_off')")->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderByDesc('occurred_at')
            ->paginate($this->perPage($request))->withQueryString();
        $today = Clock::today((string) $user->getKey());

        $totals = ['lent' => '0.00', 'borrowed' => '0.00', 'overdue' => 0];
        foreach (Loan::query()->ownedBy($user)->whereIn('status', ['open', 'partially_settled'])->get() as $loan) {
            $f = LoanLedger::figures($loan, $today);
            $totals[$loan->direction] = Money::add($totals[$loan->direction], $f['outstanding_principal']);
            $totals['overdue'] += $f['overdue'] ? 1 : 0;
        }

        return view('workspace.loans.index', [
            'loans' => $list, 'bin' => $bin, 'direction' => $direction, 'status' => $status, 'totals' => $totals,
            'figures' => $list->getCollection()->mapWithKeys(fn (Loan $l) => [$l->id => LoanLedger::figures($l, $today)])->all(),
        ]);
    }

    public function show(Request $request, string $reference): View
    {
        $loan = $this->owned($request, Loan::class, $reference);
        $loan->load(['contact' => fn ($q) => $q->withTrashed()]);
        $user = $request->user();

        return view('workspace.loans.show', [
            'loan' => $loan,
            'figures' => LoanLedger::figures($loan),
            'history' => $this->history($user->getKey(), $loan),
            'accounts' => $this->accountOptions($user),
            'now' => $this->nowInput($user),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();

        return view('workspace.loans.form', [
            'loan' => null, 'contacts' => $this->contactOptions($user), 'accounts' => $this->accountOptions($user), 'now' => $this->nowInput($user),
            'direction' => in_array($request->query('direction'), ['lent', 'borrowed'], true) ? $request->query('direction') : 'lent',
        ]);
    }

    public function store(Request $request, LoanManager $loans): RedirectResponse
    {
        $this->cleanAmounts($request, ['principal', 'interest_fixed_amount']);
        $data = $request->validate($this->rules(true), $this->messages());

        return $this->attemptWithDuplicates(fn () => $loans->create($request->user(), $data),
            fn (Loan $l) => $this->done('workspace.loans.show', $l->reference, $l->direction === 'lent' ? 'Money lent recorded' : 'Money borrowed recorded',
                'The money that changed hands was recorded in Transactions; it is not income or expense.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $loan = $this->owned($request, Loan::class, $reference, 'update');

        return view('workspace.loans.form', ['loan' => $loan, 'contacts' => $this->contactOptions($request->user(), $loan->contact_id), 'accounts' => [], 'now' => null, 'direction' => $loan->direction]);
    }

    public function update(Request $request, LoanManager $loans, string $reference): RedirectResponse
    {
        $loan = $this->owned($request, Loan::class, $reference, 'update');
        $this->cleanAmounts($request, ['interest_fixed_amount']);
        $data = $request->validate($this->rules(false), $this->messages());

        return $this->attempt(fn () => $loans->update($request->user(), $loan, $data), fn () => $this->done('workspace.loans.show', $loan->reference, 'Loan saved'));
    }

    public function repay(Request $request, LoanManager $loans, string $reference): RedirectResponse
    {
        $loan = $this->owned($request, Loan::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount', 'principal_part', 'interest_part', 'fee_part']);
        $data = $request->validate([
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'principal_part' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'interest_part' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'fee_part' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'account' => ['required', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ], ['amount.required' => 'Enter the amount.', 'amount.regex' => 'Enter an amount greater than zero, with at most two decimals.', 'account.required' => 'Choose the account.']);

        return $this->attemptWithDuplicates(fn () => $loans->repay($request->user(), $loan, $data),
            fn () => $this->done('workspace.loans.show', $loan->reference, 'Repayment recorded', 'Only interest counts as '.($loan->direction === 'lent' ? 'income' : 'expense').'; principal is never income or expense.'));
    }

    public function writeOff(Request $request, LoanManager $loans, string $reference): RedirectResponse
    {
        $loan = $this->owned($request, Loan::class, $reference, 'update');
        $data = $request->validate(['occurred_at' => ['required', 'date_format:Y-m-d\TH:i']]);

        return $this->attempt(fn () => $loans->writeOff($request->user(), $loan, $data),
            fn () => $this->done('workspace.loans.show', $loan->reference, 'Loan written off', $loan->direction === 'lent' ? 'The remaining principal is recorded as an expense (Loans Written Off).' : 'The remaining principal is recorded as income (Debt Forgiven).'));
    }

    public function destroy(Request $request, LoanManager $loans, string $reference): RedirectResponse
    {
        $loan = $this->owned($request, Loan::class, $reference, 'delete');

        return $this->attempt(fn () => $loans->delete($request->user(), $loan),
            fn () => $this->done('workspace.loans.index', [], 'Moved to the Recycle Bin', $loan->reference.' and its entries can be restored together.'));
    }

    public function restore(Request $request, LoanManager $loans, string $reference): RedirectResponse
    {
        $loan = $this->owned($request, Loan::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $loans->restore($request->user(), $loan), fn () => $this->done('workspace.loans.show', $loan->reference, 'Loan restored'));
    }

    public function forceDelete(Request $request, LoanManager $loans, string $reference): RedirectResponse
    {
        $loan = $this->owned($request, Loan::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $loans->forceDelete($request->user(), $loan),
            fn () => $this->done('workspace.loans.index', ['view' => 'deleted'], 'Deleted permanently', $loan->reference.' and its entries were deleted.'));
    }

    /** Entries in date order with their parts. @return list<object> */
    private function history(string $userId, Loan $loan): array
    {
        return DB::table('obligation_payments as op')->join('transactions as t', 't.id', '=', 'op.transaction_id')
            ->where('op.user_id', $userId)->where('op.loan_id', $loan->getKey())->whereNull('t.deleted_at')
            ->orderBy('t.occurred_at')->orderBy('t.id')
            ->get(['t.reference', 't.occurred_at', 't.status', 'op.purpose', 'op.amount_applied', 'op.principal_part', 'op.interest_part', 'op.fee_part'])->all();
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'direction' => $creating ? ['required', Rule::in(array_keys(LoanManager::DIRECTIONS))] : ['prohibited'],
            'contact_id' => ['required', 'string', 'max:26'],
            'principal' => $creating ? ['required', 'regex:'.MoneyInput::POSITIVE] : ['prohibited'],
            'account' => $creating ? ['required', 'string', 'max:40'] : ['prohibited'],
            'occurred_at' => $creating ? ['required', 'date_format:Y-m-d\TH:i'] : ['prohibited'],
            'interest_type' => ['required', Rule::in(array_keys(LoanManager::INTEREST_TYPES))],
            'interest_rate_annual' => ['nullable', 'required_if:interest_type,simple', 'string', 'max:10'],
            'interest_fixed_amount' => ['nullable', 'required_if:interest_type,fixed_amount', 'regex:'.MoneyInput::POSITIVE],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'contact_id.required' => 'Choose the person or organization.', 'principal.required' => 'Enter the amount.',
            'principal.regex' => 'Enter an amount greater than zero, with at most two decimals.', 'account.required' => 'Choose the account the money went from or into.',
            'interest_rate_annual.required_if' => 'Enter the yearly interest rate.', 'interest_fixed_amount.required_if' => 'Enter the interest amount agreed.',
        ];
    }
}
