{{--
    Financial goals (MRD Part 14). Saved = money added minus money taken out; contributions only set money aside,
    so they are never expenses and never add to net worth.
--}}
<x-layouts.app title="Financial goals">
    <x-page-header title="Financial goals" subtitle="Set a target, add money as you save it, and see what is needed each month.">
        @can('goals.create')
            <x-slot:actions><x-button :href="route('workspace.goals.create')" icon="icon-plus">New goal</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    <div class="pmm-card pmm-table-top mb-3">
        <div class="pmm-table-tabs">@include('workspace._bin-switch', ['route' => 'workspace.goals.index', 'label' => 'All goals', 'module' => 'goals'])</div>
        <form method="GET" class="pmm-table-toolbar" role="search">
            @if ($bin)<input type="hidden" name="view" value="deleted">@endif
            <div class="pmm-search"><i class="icon-search" aria-hidden="true"></i><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name or reference…" aria-label="Search goals"></div>
            <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                <option value="">Status: All</option>
                <option value="active" @selected($status === 'active')>In progress</option>
                <option value="achieved" @selected($status === 'achieved')>Achieved</option>
            </select>
            <button type="submit" class="btn btn-default"><i class="icon-funnel" aria-hidden="true"></i><span>Apply</span></button>
        </form>
    </div>

    @if ($goals->isEmpty())
        <x-section>
            @if (request()->hasAny(['q', 'status']))
                <x-state kind="no-results">No goals match your search or filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted goals appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-trophy" title="No goals yet">
                    An emergency fund, a holiday, a new phone: set a target amount and date, then add money as you put it aside.
                    @can('goals.create')<x-slot:action><x-button :href="route('workspace.goals.create')" icon="icon-plus">New goal</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-section>
    @else
        <div class="row g-3 mb-3">
            @foreach ($goals as $goal)
                @php $f = $figures[$goal->id]; @endphp
                <div class="col-md-6 col-xl-4">
                    <div class="pmm-card pmm-card-body pmm-holding-card">
                        <div class="pmm-holding-head">
                            <div class="min-w-0">
                                @if ($bin)
                                    <div class="pmm-holding-name">{{ $goal->name }}</div>
                                @else
                                    <a class="pmm-holding-name" href="{{ route('workspace.goals.show', $goal->reference) }}">{{ $goal->name }}</a>
                                @endif
                                <div class="pmm-cell-sub">{{ $goal->target_date ? 'By '.\App\View\Display::calendarDate($goal->target_date->format('Y-m-d')) : 'No target date' }}@if ($goal->linkedAccount) · {{ $goal->linkedAccount->name }}@endif</div>
                            </div>
                            @if ($goal->status === 'achieved')<x-badge tone="success" icon="icon-trophy">Achieved</x-badge>@endif
                        </div>
                        <div class="pmm-budget-figures">
                            <div><span class="pmm-budget-spent">{{ \App\Support\Money::format($f['saved']) }}</span> <span class="text-muted">of {{ \App\Support\Money::format($f['target']) }}</span></div>
                            <x-progress :value="$f['bar']" :text="$f['progress'].'%'" :label="'Saved '.$f['progress'].'% of '.$goal->name" />
                            <div class="fs-sm text-muted">
                                @if ($goal->status === 'achieved')
                                    Target reached.
                                @else
                                    {{ \App\Support\Money::format($f['remaining']).' to go'.($f['per_month'] ? ' · '.\App\Support\Money::format($f['per_month']).' a month for '.$f['months_left'].' '.($f['months_left'] === 1 ? 'month' : 'months') : '') }}
                                @endif
                            </div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mt-auto">
                            <span class="ref">{{ $goal->reference }}</span>
                            @if ($bin)
                                @include('workspace._bin-actions', ['module' => 'goals', 'key' => $goal->reference, 'name' => $goal->name,
                                    'restore' => route('workspace.goals.restore', $goal->reference), 'force' => route('workspace.goals.force-delete', $goal->reference)])
                            @else
                                <x-dropdown-actions :label="'Actions for '.$goal->name">
                                    <x-dropdown-item :href="route('workspace.goals.show', $goal->reference)" icon="icon-eye">View and add money</x-dropdown-item>
                                    @can('goals.edit')<x-dropdown-item :href="route('workspace.goals.edit', $goal->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                                </x-dropdown-actions>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="pmm-table-footer pmm-card"><x-table.pagination :paginator="$goals" /></div>
    @endif
</x-layouts.app>
