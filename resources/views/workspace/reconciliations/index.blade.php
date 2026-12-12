{{--
    Reconciliations (MRD Part 15): one row per statement compared. In progress first, then completed, newest
    statement first. A completed reconciliation is a record and has no delete action.
--}}
<x-layouts.app title="Reconciliation">
    <x-page-header title="Reconciliation" subtitle="Compare an account or card with its statement and tick what matches. Nothing is downloaded from your bank.">
        @can('reconciliation.create')
            <x-slot:actions>
                <x-button :href="route('workspace.reconciliations.create')" icon="icon-plus">Reconcile a statement</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @include('workspace._bin-switch', ['route' => 'workspace.reconciliations.index', 'label' => 'All reconciliations', 'module' => 'reconciliation'])

    <x-table label="Reconciliations" :empty="$reconciliations->isEmpty()">
        <x-slot:toolbar>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <form method="GET" action="{{ route('workspace.reconciliations.index') }}" class="d-flex gap-2">
                    @if ($bin)<input type="hidden" name="view" value="deleted">@endif
                    <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                        <option value="">Status: All</option>
                        <option value="in_progress" @selected($status === 'in_progress')>In progress</option>
                        <option value="completed" @selected($status === 'completed')>Completed</option>
                    </select>
                    <noscript><button type="submit" class="btn btn-default">Apply</button></noscript>
                </form>
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Account or card</th>
            <th scope="col">Statement date</th>
            <th scope="col" class="text-end">Statement balance</th>
            <th scope="col" class="text-end">Difference</th>
            <th scope="col">Status</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($reconciliations as $r)
            @php $holding = $r->account ?? $r->card; $name = $holding ? $holding->name.($holding->trashed() ? ' (deleted)' : '') : '—'; @endphp
            <tr>
                <td data-label="Account or card">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.reconciliations.show', $r->id) }}">{{ $name }}</a>
                    @endif
                    <div class="pmm-cell-sub">{{ $r->card_id ? 'Card' : 'Account' }}</div>
                </td>
                <td data-label="Statement date" class="text-nowrap">{{ \App\View\Display::date($r->statement_date->format('Y-m-d')) }}</td>
                <td data-label="Statement balance" class="text-end text-nowrap">{{ \App\Support\Money::format((string) $r->statement_closing_balance) }}</td>
                <td data-label="Difference" class="text-end text-nowrap @if (\App\Support\Money::compare((string) $r->difference, '0') !== 0) text-danger @endif">{{ \App\Support\Money::format((string) $r->difference, true) }}</td>
                <td data-label="Status">
                    @if ($r->status === 'completed')
                        <x-badge tone="success" icon="icon-square-check">Completed</x-badge>
                    @else
                        <x-badge tone="warning" icon="icon-hourglass">In progress</x-badge>
                    @endif
                </td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'reconciliation', 'key' => $r->id, 'name' => 'this reconciliation',
                            'restore' => route('workspace.reconciliations.restore', $r->id), 'force' => route('workspace.reconciliations.force-delete', $r->id)])
                    @else
                        <x-row-action :href="route('workspace.reconciliations.show', $r->id)" icon="icon-eye" label="Open" />
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted reconciliations that were in progress appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-square-check" title="No reconciliations yet">
                    When a bank or card statement arrives, start a reconciliation and tick the entries that appear on it. The difference must reach ₹0.00.
                    @can('reconciliation.create')<x-slot:action><x-button :href="route('workspace.reconciliations.create')" icon="icon-plus">Reconcile a statement</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$reconciliations" /></x-slot:footer>
    </x-table>
</x-layouts.app>
