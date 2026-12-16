<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Http\Controllers\Workspace\Concerns\ObligationOptions;
use App\Models\Emi;
use App\Models\EmiInstallment;
use App\Services\Obligations\EmiLedger;
use App\Services\Obligations\EmiManager;
use App\Support\Amortization;
use App\Support\Money;
use App\Support\MoneyInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

/** EMI plans (EMI), permission emi.*: plans, installment payments, prepayment and foreclosure. */
class EmiController extends Controller
{
    use HandlesFinanceRecords, ObligationOptions;

    private const PART = '/^\d{1,13}(\.\d{1,2})?$/';

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $status = array_key_exists((string) $request->query('status'), EmiManager::STATUSES) ? (string) $request->query('status') : null;
        $list = ($bin ? Emi::onlyTrashed() : Emi::query())->ownedBy($user)
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("FIELD(status, 'active', 'draft', 'closed', 'foreclosed')")->orderBy('name')
            ->paginate($this->perPage($request))->withQueryString();

        $active = Emi::query()->ownedBy($user)->where('status', 'active');
        $summary = [
            // Card EMI principal is already in the card outstanding, so it is not a separate liability.
            'liability' => Money::normalize((string) (clone $active)->where('source', '<>', 'card_emi')->sum('outstanding_principal')),
            'active' => (clone $active)->count(),
            'due' => DB::table('emi_installments as i')->join('emis as e', 'e.id', '=', 'i.emi_id')->where('i.user_id', $user->getKey())
                ->whereNull('i.deleted_at')->whereNull('e.deleted_at')->where('e.status', 'active')->whereIn('i.status', ['due', 'overdue', 'partially_paid'])
                ->selectRaw("COUNT(*) AS n, SUM(i.status = 'overdue') AS overdue, COALESCE(SUM(i.amount_due - i.amount_paid), 0) AS amount")->first(),
        ];

        return view('workspace.emi.index', [
            'plans' => $list, 'bin' => $bin, 'status' => $status, 'summary' => $summary,
            'figures' => $list->getCollection()->mapWithKeys(fn (Emi $e) => [$e->id => EmiLedger::figures($e)])->all(),
        ]);
    }

    public function show(Request $request, string $reference): View
    {
        $emi = $this->owned($request, Emi::class, $reference);
        $emi->load(['lenderContact' => fn ($q) => $q->withTrashed(), 'card' => fn ($q) => $q->withTrashed()]);
        $user = $request->user();
        $installments = EmiInstallment::query()->ownedBy($user)->where('emi_id', $emi->getKey())->orderBy('installment_no')->get();

        return view('workspace.emi.show', [
            'emi' => $emi,
            'figures' => EmiLedger::figures($emi),
            'installments' => $installments,
            'next' => $installments->first(fn ($i) => ! in_array($i->status, ['paid', 'waived'], true)),
            'history' => DB::table('obligation_payments as op')->join('transactions as t', 't.id', '=', 'op.transaction_id')
                ->leftJoin('emi_installments as i', 'i.id', '=', 'op.emi_installment_id')
                ->where('op.user_id', $user->getKey())->whereNull('t.deleted_at')
                ->where(fn ($q) => $q->where('op.emi_id', $emi->getKey())->orWhere('i.emi_id', $emi->getKey()))
                ->orderBy('t.occurred_at')->orderBy('t.id')
                ->get(['t.reference', 't.occurred_at', 'op.purpose', 'i.installment_no', 'op.amount_applied', 'op.principal_part', 'op.interest_part', 'op.fee_part'])->all(),
            'purchases' => DB::table('transactions')->where('user_id', $user->getKey())->where('funding_emi_id', $emi->getKey())->whereNull('deleted_at')
                ->orderBy('occurred_at')->get(['reference', 'occurred_at', 'amount', 'description'])->all(),
            'accounts' => $this->accountOptions($user, [$emi->payment_account_id]),
            'defaultAccount' => $emi->payment_account_id ? 'account:'.$emi->payment_account_id : null,
            'now' => $this->nowInput($user),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();

        return view('workspace.emi.form', [
            'emi' => null, 'contacts' => $this->contactOptions($user), 'accounts' => $this->accountOptions($user),
            'cards' => $this->creditCardOptions($user), 'categories' => $this->categoryOptionsOf($user, 'expense'), 'now' => $this->nowInput($user),
        ]);
    }

    /** Live EMI suggestion for the form (no data is stored or read). */
    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'principal' => ['required', 'regex:'.MoneyInput::POSITIVE], 'interest_rate_annual' => ['required', 'regex:/^\d{1,3}(\.\d{1,3})?$/'],
            'tenure_months' => ['required', 'integer', 'between:1,600'],
        ]);
        try {
            $emi = Amortization::emi(Money::normalize((string) $data['principal']), (string) $data['interest_rate_annual'], (int) $data['tenure_months']);
            $rows = Amortization::schedule(Money::normalize((string) $data['principal']), (string) $data['interest_rate_annual'], $emi, 600, (int) $data['tenure_months']);
        } catch (InvalidArgumentException) {
            return response()->json(['emi' => null]);
        }
        $interest = array_reduce($rows, fn ($sum, $r) => Money::add($sum, $r['interest']), '0.00');

        return response()->json(['emi' => $emi, 'emi_text' => Money::format($emi), 'interest_text' => Money::format($interest)]);
    }

    public function store(Request $request, EmiManager $emis): RedirectResponse
    {
        $this->cleanAmounts($request, ['principal', 'emi_amount']);
        $request->merge(['purchases' => collect((array) $request->input('purchases', []))->map(fn ($row) => is_array($row) ? array_merge($row, ['amount' => MoneyInput::clean($row['amount'] ?? '')]) : $row)->all()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'lender_contact_id' => ['nullable', 'string', 'max:26'],
            'source' => ['required', Rule::in(array_keys(EmiManager::SOURCES))],
            'disbursement_mode' => ['nullable', 'required_unless:source,card_emi', Rule::in(['to_account', 'to_seller'])],
            'card_id' => ['nullable', 'required_if:source,card_emi', 'string', 'max:26'],
            'principal' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'interest_rate_annual' => ['required', 'regex:/^\d{1,3}(\.\d{1,3})?$/'],
            'tenure_months' => ['required', 'integer', 'between:1,600'],
            'emi_amount' => ['nullable', 'regex:'.MoneyInput::POSITIVE],
            'first_due_date' => ['required', 'date_format:Y-m-d'],
            'payment_account_id' => ['nullable', 'string', 'max:26'],
            'occurred_at' => ['nullable', 'required_unless:source,card_emi', 'date_format:Y-m-d\TH:i'],
            'account' => ['nullable', 'required_if:disbursement_mode,to_account', 'string', 'max:40'],
            'purchases' => ['nullable', 'array', 'max:20'],
            'purchases.*.category_id' => ['nullable', 'string', 'max:26'],
            'purchases.*.amount' => ['nullable', 'string', 'max:20'],
            'purchases.*.description' => ['nullable', 'string', 'max:255'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ], [
            'principal.regex' => 'Enter the loan amount, with at most two decimals.', 'interest_rate_annual.regex' => 'Enter the yearly rate, for example 9.5 (0 for a no-cost EMI).',
            'disbursement_mode.required_unless' => 'Choose how the loan amount was paid out.', 'card_id.required_if' => 'Choose the credit card.',
            'occurred_at.required_unless' => 'Enter when the loan amount was paid out.', 'account.required_if' => 'Choose the account the loan was paid into.',
        ]);

        return $this->attemptWithDuplicates(fn () => $emis->create($request->user(), $data),
            fn (Emi $e) => $this->done('workspace.emi.show', $e->reference, 'EMI plan created', 'Its '.$e->tenure_months.' installments are scheduled. Record each payment when you make it.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $emi = $this->owned($request, Emi::class, $reference, 'update');
        $user = $request->user();

        return view('workspace.emi.form', ['emi' => $emi, 'contacts' => $this->contactOptions($user, $emi->lender_contact_id), 'accounts' => $this->accountOptions($user, [$emi->payment_account_id]), 'cards' => [], 'categories' => [], 'now' => null]);
    }

    public function update(Request $request, EmiManager $emis, string $reference): RedirectResponse
    {
        $emi = $this->owned($request, Emi::class, $reference, 'update');
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'lender_contact_id' => ['nullable', 'string', 'max:26'], 'payment_account_id' => ['nullable', 'string', 'max:26']]);

        return $this->attempt(fn () => $emis->update($request->user(), $emi, $data), fn () => $this->done('workspace.emi.show', $emi->reference, 'EMI plan saved'));
    }

    public function pay(Request $request, EmiManager $emis, string $reference): RedirectResponse
    {
        $emi = $this->owned($request, Emi::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount', 'principal_part', 'interest_part', 'fee_part']);
        $data = $request->validate([
            'installment' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE],
            'principal_part' => ['nullable', 'regex:'.self::PART], 'interest_part' => ['nullable', 'regex:'.self::PART], 'fee_part' => ['nullable', 'regex:'.self::PART],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'holding' => [$emi->source === 'card_emi' ? 'nullable' : 'required', 'string', 'max:40'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ], ['amount.regex' => 'Enter an amount greater than zero, with at most two decimals.', 'holding.required' => 'Choose the account you paid from.']);
        $installment = EmiInstallment::query()->ownedBy($request->user())->where('emi_id', $emi->getKey())->whereKey($data['installment'])->firstOrFail();

        return $this->attemptWithDuplicates(fn () => $emis->payInstallment($request->user(), $emi, $installment, $data),
            fn () => $this->done('workspace.emi.show', $emi->reference, 'Installment payment recorded', 'Only the interest and fees count as expense; the principal lowers what you owe.'));
    }

    public function prepay(Request $request, EmiManager $emis, string $reference): RedirectResponse
    {
        $emi = $this->owned($request, Emi::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount']);
        $data = $request->validate([
            'amount' => ['required', 'regex:'.MoneyInput::POSITIVE], 'keep' => ['required', Rule::in(['emi', 'tenure'])],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'], 'holding' => [$emi->source === 'card_emi' ? 'nullable' : 'required', 'string', 'max:40'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ], ['keep.required' => 'Choose what to keep.', 'holding.required' => 'Choose the account you paid from.']);

        return $this->attemptWithDuplicates(fn () => $emis->prepay($request->user(), $emi, $data),
            fn () => $this->done('workspace.emi.show', $emi->reference, 'Prepayment recorded', 'The unpaid installments were worked out again.'));
    }

    public function foreclose(Request $request, EmiManager $emis, string $reference): RedirectResponse
    {
        $emi = $this->owned($request, Emi::class, $reference, 'update');
        $this->cleanAmounts($request, ['fee_part']);
        $data = $request->validate([
            'fee_part' => ['nullable', 'regex:'.self::PART], 'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'holding' => [$emi->source === 'card_emi' ? 'nullable' : 'required', 'string', 'max:40'], 'confirm_duplicate' => ['nullable', 'boolean'],
        ], ['holding.required' => 'Choose the account you paid from.']);

        return $this->attemptWithDuplicates(fn () => $emis->foreclose($request->user(), $emi, $data),
            fn () => $this->done('workspace.emi.show', $emi->reference, 'EMI plan foreclosed', 'The remaining installments are waived.'));
    }

    public function destroy(Request $request, EmiManager $emis, string $reference): RedirectResponse
    {
        $emi = $this->owned($request, Emi::class, $reference, 'delete');

        return $this->attempt(fn () => $emis->delete($request->user(), $emi),
            fn () => $this->done('workspace.emi.index', [], 'Moved to the Recycle Bin', $emi->name.' and all its entries can be restored together.'));
    }

    public function restore(Request $request, EmiManager $emis, string $reference): RedirectResponse
    {
        $emi = $this->owned($request, Emi::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $emis->restore($request->user(), $emi), fn () => $this->done('workspace.emi.show', $emi->reference, 'EMI plan restored'));
    }

    public function forceDelete(Request $request, EmiManager $emis, string $reference): RedirectResponse
    {
        $emi = $this->owned($request, Emi::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $emis->forceDelete($request->user(), $emi),
            fn () => $this->done('workspace.emi.index', ['view' => 'deleted'], 'Deleted permanently', $emi->name.' and its entries were deleted.'));
    }
}
