{{--
    Financial goals (MRD Part 14). Saved = money added minus money taken out; contributions only set money aside,
    so they are never expenses and never add to net worth.
--}}
<x-layouts.app title="Financial goals">
    <x-page-header title="Financial goals">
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
                    <div class="pmm-card pmm-card-body pmm-goal-card h-100">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            @if ($bin)
                                <div class="pmm-card-title">{{ $goal->name }}</div>
                            @else
                                <a class="pmm-card-title text-reset" href="{{ route('workspace.goals.show', $goal->reference) }}">{{ $goal->name }}</a>
                            @endif
                            @if ($bin)
                                @include('workspace._bin-actions', ['module' => 'goals', 'key' => $goal->reference, 'name' => $goal->name,
                                    'restore' => route('workspace.goals.restore', $goal->reference), 'force' => route('workspace.goals.force-delete', $goal->reference)])
                            @elseif (auth()->user()->can('goals.edit'))
                                <x-dropdown-actions :label="'Actions for '.$goal->name">
                                    <x-dropdown-item :href="route('workspace.goals.edit', $goal->reference)" icon="icon-pencil">Edit</x-dropdown-item>
                                </x-dropdown-actions>
                            @endif
                        </div>
                        <div class="pmm-goal-amount">{{ \App\Support\Money::format($f['saved']) }}</div>
                        <div class="pmm-cell-sub">of {{ \App\Support\Money::format($f['target']) }}{{ $goal->target_date ? ' · by '.\App\View\Display::calendarDate($goal->target_date->format('Y-m-d')) : '' }}@if ($goal->linkedAccount) · {{ $goal->linkedAccount->name }}@endif</div>
                        <div class="d-flex justify-content-between gap-2 mt-3 fs-sm">
                            <span class="fw-semibold">{{ $goal->status === 'achieved' ? 'Achieved' : $f['progress'].'% saved' }}</span>
                            @if ($goal->status !== 'achieved' && $f['per_month'])<span class="text-muted">{{ \App\Support\Money::format($f['per_month']) }} a month to stay on track</span>@endif
                        </div>
                        <div class="progress mt-1" role="progressbar" aria-label="Saved {{ $f['progress'] }}% of {{ $goal->name }}" aria-valuenow="{{ (int) $f['bar'] }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar bg-success" style="width: {{ min(100, max(0, (int) $f['bar'])) }}%"></div>
                        </div>
                        @unless ($bin)
                            <div class="d-flex gap-2 mt-3">
                                @if ($goal->status === 'achieved')
                                    <x-badge tone="neutral">Achieved</x-badge>
                                @else
                                    @can('goals.edit')<x-button :href="route('workspace.goals.show', $goal->reference).'#add-money'">Add money</x-button>@endcan
                                    <x-button :href="route('workspace.goals.show', $goal->reference)" variant="default">Open</x-button>
                                @endif
                            </div>
                        @endunless
                    </div>
                </div>
            @endforeach
        </div>
        <div class="pmm-table-footer pmm-grid-footer"><x-table.pagination :paginator="$goals" /></div>
    @endif
</x-layouts.app>
