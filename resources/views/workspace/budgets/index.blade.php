{{--
    Budgets (MRD Part 14). Each card shows the budget's current period: spent against the limit, what is left
    and the progress (coloured at the alert threshold and over 100%). Amounts are never added across budgets,
    because two budgets can cover the same category (Financial Calculation Rules, T-32).
--}}
<x-layouts.app title="Budgets">
    <x-page-header title="Budgets" subtitle="Spending is worked out from your completed transactions, net of refunds. Transfers and card bill payments never count.">
        @can('budgets.create')
            <x-slot:actions><x-button :href="route('workspace.budgets.create')" icon="icon-plus">New budget</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    <div class="pmm-card pmm-table-top mb-3">
        <div class="pmm-table-tabs">@include('workspace._bin-switch', ['route' => 'workspace.budgets.index', 'label' => 'All budgets', 'module' => 'budgets'])</div>
        <form method="GET" class="pmm-table-toolbar" role="search">
            @if ($bin)<input type="hidden" name="view" value="deleted">@endif
            <div class="pmm-search"><i class="icon-search" aria-hidden="true"></i><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name or reference…" aria-label="Search budgets"></div>
            @unless ($bin)
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    @foreach (\App\Services\Planning\BudgetManager::STATUSES as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach
                </select>
            @endunless
            <button type="submit" class="btn btn-default"><i class="icon-funnel" aria-hidden="true"></i><span>Apply</span></button>
        </form>
    </div>

    @if ($budgets->isEmpty())
        <x-section>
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
        </x-section>
    @else
        <div class="row g-3 mb-3">
            @foreach ($budgets as $budget)
                @php $row = $rows[$budget->id] ?? null; $f = $row['figures'] ?? null; @endphp
                <div class="col-md-6 col-xl-4">
                    <div class="pmm-card pmm-card-body pmm-holding-card">
                        <div class="pmm-holding-head">
                            <div class="min-w-0">
                                @if ($bin)
                                    <div class="pmm-holding-name">{{ $budget->name }}</div>
                                @else
                                    <a class="pmm-holding-name" href="{{ route('workspace.budgets.show', $budget->reference) }}">{{ $budget->name }}</a>
                                @endif
                                <div class="pmm-cell-sub">{{ $row ? $row['period']->label : \App\Services\Planning\PeriodCalculator::TYPES[$budget->period_type] ?? '' }}@if ($row && $row['state'] !== 'current') · {{ $row['state'] === 'upcoming' ? 'starts '.\App\View\Display::calendarDate($row['period']->start) : 'ended' }}@endif</div>
                            </div>
                            @if ($budget->status === 'archived')<x-badge tone="neutral">Archived</x-badge>@elseif ($f && $f['over'])<x-badge tone="danger" icon="icon-triangle-alert">Over</x-badge>@endif
                        </div>
                        @if ($f)
                            <div class="pmm-budget-figures">
                                <div><span class="pmm-budget-spent">{{ \App\Support\Money::format($f['spent']) }}</span> <span class="text-muted">of {{ \App\Support\Money::format($f['limit']) }}</span></div>
                                <x-progress kind="budget" :value="$f['bar']" :text="$f['progress'].'%'" :threshold="$budget->alert_threshold_percent ?? 100" :label="'Spent '.$f['progress'].'% of '.$budget->name" />
                                <div @class(['fs-sm', 'text-expense fw-semibold' => $f['over'], 'text-muted' => ! $f['over']])>
                                    {{ $f['over'] ? \App\Support\Money::format(\App\Support\Money::negate($f['remaining'])).' over the limit' : \App\Support\Money::format($f['remaining']).' left' }}
                                </div>
                            </div>
                        @endif
                        <div class="d-flex align-items-center justify-content-between mt-auto">
                            <span class="ref">{{ $budget->reference }}</span>
                            @if ($bin)
                                @include('workspace._bin-actions', ['module' => 'budgets', 'key' => $budget->reference, 'name' => $budget->name,
                                    'restore' => route('workspace.budgets.restore', $budget->reference), 'force' => route('workspace.budgets.force-delete', $budget->reference)])
                            @else
                                <x-dropdown-actions :label="'Actions for '.$budget->name">
                                    <x-dropdown-item :href="route('workspace.budgets.show', $budget->reference)" icon="icon-eye">View</x-dropdown-item>
                                    @can('budgets.edit')<x-dropdown-item :href="route('workspace.budgets.edit', $budget->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                                </x-dropdown-actions>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="pmm-table-footer pmm-card"><x-table.pagination :paginator="$budgets" /></div>
    @endif
</x-layouts.app>
