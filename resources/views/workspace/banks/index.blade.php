{{-- Bank institutions (Banks tab of Accounts). A bank that accounts or cards use cannot be deleted. --}}
<x-layouts.app title="Banks">
    <x-page-header title="Accounts" subtitle="The banks your accounts and cards belong to.">
        @can('accounts.create')
            <x-slot:actions><x-button :href="route('workspace.banks.create')" icon="icon-plus">Add bank</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace.accounts._tabs')
    @include('workspace._bin-note')

    <x-table label="Banks" :empty="$banks->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.banks.index', 'label' => 'All banks', 'module' => 'accounts'])</x-slot:tabs>
        <x-slot:toolbar><x-table.toolbar placeholder="Search bank, branch or reference…" :keep="['per_page', 'view']" /></x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Bank</th><th scope="col">Reference</th><th scope="col">IFSC</th><th scope="col">Used by</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($banks as $bank)
            <tr>
                <td data-label="Bank"><span class="pmm-cell-title">{{ $bank->name }}</span>@if ($bank->branch)<div class="pmm-cell-sub">{{ $bank->branch }}</div>@endif</td>
                <td data-label="Reference"><span class="ref">{{ $bank->reference }}</span></td>
                <td data-label="IFSC">{{ $bank->ifsc_code ?? '—' }}</td>
                <td data-label="Used by">
                    @php $a = (int) ($counts['accounts'][$bank->id] ?? 0); $c = (int) ($counts['cards'][$bank->id] ?? 0); @endphp
                    {{ $a }} {{ \Illuminate\Support\Str::plural('account', $a) }} · {{ $c }} {{ \Illuminate\Support\Str::plural('card', $c) }}
                </td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'accounts', 'key' => $bank->reference, 'name' => $bank->name,
                            'restore' => route('workspace.banks.restore', $bank->reference), 'force' => route('workspace.banks.force-delete', $bank->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$bank->name">
                            @can('accounts.edit')<x-dropdown-item :href="route('workspace.banks.edit', $bank->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                            @can('accounts.create')<x-dropdown-item :href="route('workspace.accounts.create')" icon="icon-plus">Add an account</x-dropdown-item>@endcan
                            @can('accounts.delete')
                                <x-dropdown-item divider />
                                <x-dropdown-item :modal="'delete-'.$bank->reference" icon="icon-trash-2" danger>Delete</x-dropdown-item>
                            @endcan
                        </x-dropdown-actions>
                        @can('accounts.delete')
                            @push('modals')
                                <x-confirm-modal :id="'delete-'.$bank->reference" :title="'Delete '.$bank->name.'?'" :action="route('workspace.banks.destroy', $bank->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">Only a bank that no account or card uses can be deleted.</x-confirm-modal>
                            @endpush
                        @endcan
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->filled('q'))
                <x-state kind="no-results">No banks match your search.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted banks appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-landmark" title="No banks yet">Add the banks you hold accounts or cards with.
                    @can('accounts.create')<x-slot:action><x-button :href="route('workspace.banks.create')" icon="icon-plus">Add bank</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$banks" /></x-slot:footer>
    </x-table>
</x-layouts.app>
