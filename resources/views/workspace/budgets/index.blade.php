{{--
    Budgets (MRD Part 14). Each card shows the budget's current period: spent against the limit, what is left
    and the progress (coloured at the alert threshold and over 100%). Amounts are never added across budgets,
    because two budgets can cover the same category (Financial Calculation Rules, T-32).
--}}
<x-layouts.app title="Budgets">
    <x-page-header title="Budgets" subtitle="Net of refunds. Transfers and card bill payments never count.">
        @can('budgets.create')
            <x-slot:actions><x-button :href="route('workspace.budgets.create')" icon="icon-plus">New budget</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    <x-table label="Budgets" :empty="$budgets->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.budgets.index', 'label' => 'All budgets', 'module' => 'budgets'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search budgets" :keep="['per_page', 'view']">
                @unless ($bin)
                    <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                        @foreach (\App\Services\Planning\BudgetManager::STATUSES as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach
                    </select>
                @endunless
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Budget</th>
            <th scope="col">Period</th>
            <th scope="col" class="pmm-col-meter-wide">Spent</th>
            <th scope="col" class="text-end">Left</th>
            <th scope="col">Status</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($budgets as $budget)
            @php $row = $rows[$budget->id] ?? null; $f = $row['figures'] ?? null; @endphp
            <tr>
                <td data-label="Budget">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $budget->name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.budgets.show', $budget->reference) }}" title="{{ $budget->reference }}">{{ $budget->name }}</a>
                    @endif
                    <div class="pmm-cell-sub">{{ \App\Services\Planning\PeriodCalculator::TYPES[$budget->period_type] ?? '' }}</div>
                </td>
                <td data-label="Period" class="text-nowrap">{{ $row ? $row['period']->label : '—' }}@if ($row && $row['state'] !== 'current')<div class="pmm-cell-sub">{{ $row['state'] === 'upcoming' ? 'starts '.\App\View\Display::calendarDate($row['period']->start) : 'ended' }}</div>@endif</td>
                <td data-label="Spent" class="pmm-col-meter-wide">
                    @if ($f)
                        <div class="d-flex justify-content-between gap-2 fs-sm"><span class="fw-semibold">{{ \App\Support\Money::format($f['spent']) }}</span><span class="text-muted">of {{ \App\Support\Money::format($f['limit']) }}</span></div>
                        @php $tone = $f['over'] ? 'bg-over' : ($f['progress'] >= ($budget->alert_threshold_percent ?? 100) ? 'bg-warn' : 'bg-primary-token'); @endphp
                        <div class="progress mt-1" role="progressbar" aria-label="Spent {{ $f['progress'] }}% of {{ $budget->name }}" aria-valuenow="{{ (int) $f['bar'] }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar {{ $tone }}" style="width: {{ min(100, max(0, (int) $f['bar'])) }}%"></div>
                        </div>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td data-label="Left" @class(['text-end text-nowrap', 'text-expense fw-semibold' => $f && $f['over']])>
                    @if ($f){{ $f['over'] ? \App\Support\Money::format(\App\Support\Money::negate($f['remaining'])).' over the limit' : \App\Support\Money::format($f['remaining']) }}@else — @endif
                </td>
                <td data-label="Status">
                    @if ($budget->status === 'archived')<x-badge tone="neutral">Archived</x-badge>@elseif ($f && $f['over'])<x-badge tone="danger">Over</x-badge>@else<x-badge tone="success">On track</x-badge>@endif
                </td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'budgets', 'key' => $budget->reference, 'name' => $budget->name,
                            'restore' => route('workspace.budgets.restore', $budget->reference), 'force' => route('workspace.budgets.force-delete', $budget->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$budget->name">
                            <x-dropdown-item :href="route('workspace.budgets.show', $budget->reference)" icon="icon-eye">View</x-dropdown-item>
                            @can('budgets.edit')<x-dropdown-item :href="route('workspace.budgets.edit', $budget->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                        </x-dropdown-actions>
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->filled('q'))
                <x-state kind="no-results">No budgets match your search.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted budgets appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-chart-pie" title="No {{ $status === 'archived' ? 'archived ' : '' }}budgets yet">
                    Set a monthly limit for groceries, a yearly limit for travel, or one total for everything. You get an alert when spending reaches the level you choose.
                    @can('budgets.create')<x-slot:action><x-button :href="route('workspace.budgets.create')" icon="icon-plus">New budget</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$budgets" /></x-slot:footer>
    </x-table>
</x-layouts.app>
