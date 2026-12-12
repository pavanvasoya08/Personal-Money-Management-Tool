{{--
    Bank and cash accounts. Balances are cached sums of completed transactions (recalculated on every change).
    A closed account keeps counting its balance.
--}}
<x-layouts.app title="Accounts">
    <x-page-header title="Accounts" subtitle="Your bank accounts and cash. Only the last four digits of an account number are kept.">
        @can('accounts.create')
            <x-slot:actions>
                <x-button :href="route('workspace.accounts.create', ['type' => 'cash'])" variant="default" icon="icon-banknote">Add cash</x-button>
                <x-button :href="route('workspace.accounts.create')" icon="icon-plus">Add bank account</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace.accounts._tabs')

    @unless ($bin)
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Total in accounts" icon="icon-wallet" tone="primary"><x-money :amount="(string) $kpi->total" /><x-slot:foot>Bank and cash, including closed accounts</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-3"><x-stat-card label="In bank accounts" icon="icon-landmark" tone="info"><x-money :amount="(string) $kpi->bank" /></x-stat-card></div>
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Cash" icon="icon-banknote" tone="income"><x-money :amount="(string) $kpi->cash" /></x-stat-card></div>
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Active accounts" icon="icon-circle-check" tone="primary">{{ (int) $kpi->active_count }}</x-stat-card></div>
        </div>
    @endunless

    @include('workspace._bin-note')

    <x-table label="Accounts" :empty="$accounts->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.accounts.index', 'label' => 'All accounts', 'module' => 'accounts'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search name or reference…" :keep="['sort', 'dir', 'per_page', 'view']">
                <select name="type" class="form-select w-auto" aria-label="Type" data-auto-submit>
                    <option value="">Type: All</option>
                    <option value="bank" @selected(request('type') === 'bank')>Bank</option>
                    <option value="cash" @selected(request('type') === 'cash')>Cash</option>
                </select>
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="closed" @selected(request('status') === 'closed')>Closed</option>
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <x-table.sort column="name">Account</x-table.sort>
            <x-table.sort column="reference">Reference</x-table.sort>
            <th scope="col">Type</th>
            <th scope="col">Status</th>
            <x-table.sort column="balance" align="end">Balance</x-table.sort>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($accounts as $account)
            <tr>
                <td data-label="Account">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $account->name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.accounts.show', $account->reference) }}">{{ $account->name }}</a>
                    @endif
                    <div class="pmm-cell-sub">{{ $account->account_type === 'bank' ? ($account->bankInstitution?->name ?? 'Bank in Recycle Bin') : 'Cash' }}@if ($account->account_number_last4) · ••{{ $account->account_number_last4 }}@endif</div>
                </td>
                <td data-label="Reference"><span class="ref">{{ $account->reference }}</span></td>
                <td data-label="Type">{{ $account->account_type === 'bank' ? \App\Services\Finance\AccountManager::SUBTYPES[$account->bank_account_subtype] ?? 'Bank' : 'Cash' }}</td>
                <td data-label="Status"><x-status-badge :status="$account->status" /></td>
                <td data-label="Balance" class="text-end text-nowrap"><x-money :amount="(string) $account->current_balance" /></td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'accounts', 'key' => $account->reference, 'name' => $account->name,
                            'restore' => route('workspace.accounts.restore', $account->reference), 'force' => route('workspace.accounts.force-delete', $account->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$account->name">
                            <x-dropdown-item :href="route('workspace.accounts.show', $account->reference)" icon="icon-eye">View</x-dropdown-item>
                            @can('transactions.view')<x-dropdown-item :href="route('workspace.transactions.index', ['holding' => 'account:'.$account->id])" icon="icon-list">Transactions</x-dropdown-item>@endcan
                            @can('accounts.edit')<x-dropdown-item :href="route('workspace.accounts.edit', $account->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                        </x-dropdown-actions>
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'type', 'status']))
                <x-state kind="no-results">No accounts match your search or filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted accounts appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-wallet" title="No accounts yet">Add your bank accounts and cash with their balance on a start date. Transactions are recorded from that date.
                    @can('accounts.create')<x-slot:action><x-button :href="route('workspace.accounts.create')" icon="icon-plus">Add bank account</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$accounts" /></x-slot:footer>
    </x-table>
</x-layouts.app>
