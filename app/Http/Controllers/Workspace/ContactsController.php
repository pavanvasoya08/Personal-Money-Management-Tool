<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Contact;
use App\Services\Finance\ContactManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Payees and payers (CON), permission contacts.*. */
class ContactsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $contacts = ($bin ? Contact::onlyTrashed() : Contact::query())->ownedBy($user)
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $this->like((string) $request->query('q')))
                ->orWhere('reference', 'like', $this->like((string) $request->query('q')))->orWhere('email', 'like', $this->like((string) $request->query('q')))->orWhere('phone', 'like', $this->like((string) $request->query('q')))))
            ->when(array_key_exists((string) $request->query('type'), ContactManager::TYPES), fn ($q) => $q->where('contact_type', $request->query('type')))
            ->orderBy('name')->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();
        $counts = DB::table('transactions')->where('user_id', $user->getKey())->whereNull('deleted_at')->whereIn('contact_id', $contacts->getCollection()->modelKeys())
            ->groupBy('contact_id')->selectRaw('contact_id AS id, COUNT(*) AS n')->pluck('n', 'id');

        return view('workspace.contacts.index', ['contacts' => $contacts, 'bin' => $bin, 'counts' => $counts]);
    }

    public function create(): View
    {
        return view('workspace.contacts.form', ['contact' => null]);
    }

    public function store(Request $request, ContactManager $contacts): RedirectResponse
    {
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $contacts->create($request->user(), $data),
            fn (Contact $contact) => $this->done('workspace.contacts.index', [], 'Payee or payer added', $contact->name.' ('.$contact->reference.') was added.'));
    }

    public function edit(Request $request, string $reference): View
    {
        return view('workspace.contacts.form', ['contact' => $this->owned($request, Contact::class, $reference, 'update')]);
    }

    public function update(Request $request, ContactManager $contacts, string $reference): RedirectResponse
    {
        $contact = $this->owned($request, Contact::class, $reference, 'update');
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $contacts->update($request->user(), $contact, $data),
            fn () => $this->done('workspace.contacts.index', [], 'Payee or payer updated'));
    }

    public function destroy(Request $request, ContactManager $contacts, string $reference): RedirectResponse
    {
        $contact = $this->owned($request, Contact::class, $reference, 'delete');

        return $this->attempt(fn () => $contacts->delete($request->user(), $contact),
            fn () => $this->done('workspace.contacts.index', [], 'Moved to the Recycle Bin', 'Transactions that name '.$contact->name.' keep showing it.'));
    }

    public function restore(Request $request, ContactManager $contacts, string $reference): RedirectResponse
    {
        $contact = $this->owned($request, Contact::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $contacts->restore($request->user(), $contact),
            fn () => $this->done('workspace.contacts.index', [], 'Payee or payer restored'));
    }

    public function forceDelete(Request $request, ContactManager $contacts, string $reference): RedirectResponse
    {
        $contact = $this->owned($request, Contact::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $contacts->forceDelete($request->user(), $contact),
            fn () => $this->done('workspace.contacts.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'contact_type' => ['required', Rule::in(array_keys(ContactManager::TYPES))],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+()\-\s]{6,20}$/'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
