<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\BankInstitution;
use App\Services\Finance\BankInstitutionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Bank institutions (BNK), shown as the "Banks" tab of Accounts (permission accounts.*). */
class BankInstitutionsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $query = ($bin ? BankInstitution::onlyTrashed() : BankInstitution::query())->ownedBy($user)
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))
                ->orWhere('branch', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->orderBy('name');

        $banks = $query->paginate($this->perPage($request))->withQueryString();
        $ids = $banks->getCollection()->modelKeys();
        $counts = [
            'accounts' => DB::table('accounts')->where('user_id', $user->getKey())->whereNull('deleted_at')->whereIn('bank_institution_id', $ids)->groupBy('bank_institution_id')->selectRaw('bank_institution_id AS id, COUNT(*) AS n')->pluck('n', 'id'),
            'cards' => DB::table('cards')->where('user_id', $user->getKey())->whereNull('deleted_at')->whereIn('issuer_bank_institution_id', $ids)->groupBy('issuer_bank_institution_id')->selectRaw('issuer_bank_institution_id AS id, COUNT(*) AS n')->pluck('n', 'id'),
        ];

        return view('workspace.banks.index', ['banks' => $banks, 'bin' => $bin, 'counts' => $counts]);
    }

    public function create(): View
    {
        return view('workspace.banks.form', ['bank' => null]);
    }

    public function store(Request $request, BankInstitutionManager $banks): RedirectResponse
    {
        $data = $request->validate($this->rules(), ['ifsc_code.regex' => 'Enter the 11-character IFSC, for example ABCD0123456.']);

        return $this->attempt(fn () => $banks->create($request->user(), $data),
            fn (BankInstitution $bank) => $this->done('workspace.banks.index', [], 'Bank added', $bank->name.' ('.$bank->reference.') was added.'));
    }

    public function edit(Request $request, string $reference): View
    {
        return view('workspace.banks.form', ['bank' => $this->owned($request, BankInstitution::class, $reference, 'update')]);
    }

    public function update(Request $request, BankInstitutionManager $banks, string $reference): RedirectResponse
    {
        $bank = $this->owned($request, BankInstitution::class, $reference, 'update');
        $data = $request->validate($this->rules(), ['ifsc_code.regex' => 'Enter the 11-character IFSC, for example ABCD0123456.']);

        return $this->attempt(fn () => $banks->update($request->user(), $bank, $data),
            fn () => $this->done('workspace.banks.index', [], 'Bank updated'));
    }

    public function destroy(Request $request, BankInstitutionManager $banks, string $reference): RedirectResponse
    {
        $bank = $this->owned($request, BankInstitution::class, $reference, 'delete');

        return $this->attempt(fn () => $banks->delete($request->user(), $bank),
            fn () => $this->done('workspace.banks.index', [], 'Moved to the Recycle Bin', 'You can restore it from the Recycle Bin view.'));
    }

    public function restore(Request $request, BankInstitutionManager $banks, string $reference): RedirectResponse
    {
        $bank = $this->owned($request, BankInstitution::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $banks->restore($request->user(), $bank),
            fn () => $this->done('workspace.banks.index', [], 'Bank restored'));
    }

    public function forceDelete(Request $request, BankInstitutionManager $banks, string $reference): RedirectResponse
    {
        $bank = $this->owned($request, BankInstitution::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $banks->forceDelete($request->user(), $bank),
            fn () => $this->done('workspace.banks.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'branch' => ['nullable', 'string', 'max:150'],
            'ifsc_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
