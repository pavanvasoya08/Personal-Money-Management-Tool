{{-- Payees and payers (CON). A contact in the Recycle Bin still shows on the transactions that name it. --}}
<x-layouts.app title="Payees and payers">
    <x-page-header title="Payees and payers" subtitle="People and organisations you pay or receive money from.">
        @can('contacts.create')
            <x-slot:actions><x-button :href="route('workspace.contacts.create')" icon="icon-plus">Add payee or payer</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    <x-table label="Payees and payers" :empty="$contacts->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.contacts.index', 'label' => 'All payees and payers', 'module' => 'contacts'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search name, phone, email or reference…" :keep="['per_page', 'view']">
                <select name="type" class="form-select w-auto" aria-label="Type" data-auto-submit>
                    <option value="">Type: All</option>
                    @foreach (\App\Services\Finance\ContactManager::TYPES as $value => $label)<option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>@endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Name</th><th scope="col">Reference</th><th scope="col">Type</th><th scope="col">Contact details</th><th scope="col">Transactions</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($contacts as $contact)
            <tr>
                <td data-label="Name"><div class="d-flex align-items-center gap-2"><x-avatar :name="$contact->name" /><span class="pmm-cell-title">{{ $contact->name }}</span></div></td>
                <td data-label="Reference"><span class="ref">{{ $contact->reference }}</span></td>
                <td data-label="Type">{{ \App\Services\Finance\ContactManager::TYPES[$contact->contact_type] ?? 'Person' }}</td>
                <td data-label="Contact details">
                    @if ($contact->phone)<div>{{ $contact->phone }}</div>@endif
                    @if ($contact->email)<div class="pmm-cell-sub">{{ $contact->email }}</div>@endif
                    @if (! $contact->phone && ! $contact->email)<span class="text-muted">—</span>@endif
                </td>
                <td data-label="Transactions">
                    @php $n = (int) ($counts[$contact->id] ?? 0); @endphp
                    @if ($n && ! $bin && auth()->user()->can('transactions.view'))
                        <a href="{{ route('workspace.transactions.index', ['contact' => $contact->id]) }}">{{ $n }}</a>
                    @else
                        {{ $n }}
                    @endif
                </td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'contacts', 'key' => $contact->reference, 'name' => $contact->name,
                            'restore' => route('workspace.contacts.restore', $contact->reference), 'force' => route('workspace.contacts.force-delete', $contact->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$contact->name">
                            @can('contacts.edit')<x-dropdown-item :href="route('workspace.contacts.edit', $contact->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                            @can('contacts.delete')
                                <x-dropdown-item divider />
                                <x-dropdown-item :modal="'delete-'.$contact->reference" icon="icon-trash-2" danger>Delete</x-dropdown-item>
                            @endcan
                        </x-dropdown-actions>
                        @can('contacts.delete')
                            @push('modals')
                                <x-confirm-modal :id="'delete-'.$contact->reference" :title="'Delete '.$contact->name.'?'" :action="route('workspace.contacts.destroy', $contact->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">Transactions that name this payee or payer keep showing it.</x-confirm-modal>
                            @endpush
                        @endcan
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'type']))
                <x-state kind="no-results">No payees or payers match your search.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted payees and payers appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-contact" title="No payees or payers yet">Add the people and organisations you pay or receive money from, then pick them on transactions.
                    @can('contacts.create')<x-slot:action><x-button :href="route('workspace.contacts.create')" icon="icon-plus">Add payee or payer</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$contacts" /></x-slot:footer>
    </x-table>
</x-layouts.app>
