{{--
    What If simulator (MRD Part 19): saved scenarios. Every figure here is hypothetical; real records never change.
--}}
@use('App\Support\Money')
<x-layouts.app title="What If simulator">
    <x-page-header title="What If simulator" subtitle="Try out changes to your income, spending, EMI prepayments and goals, and see where they lead. Nothing here changes your real records.">
        @can('simulator.create')
            <x-slot:actions><x-button :href="route('workspace.simulator.create')" icon="icon-plus">New scenario</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    <div class="pmm-card pmm-table-top mb-3">
        <div class="pmm-table-tabs">@include('workspace._bin-switch', ['route' => 'workspace.simulator.index', 'label' => 'All scenarios', 'module' => 'simulator'])</div>
        <form method="GET" class="pmm-table-toolbar" role="search">
            @if ($bin)<input type="hidden" name="view" value="deleted">@endif
            <div class="pmm-search"><i class="icon-search" aria-hidden="true"></i><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search scenarios…" aria-label="Search scenarios"></div>
            <button type="submit" class="btn btn-default"><i class="icon-funnel" aria-hidden="true"></i><span>Apply</span></button>
        </form>
    </div>

    @if ($scenarios->isEmpty())
        <x-section>
            @if (request()->filled('q'))
                <x-state kind="no-results">No scenarios match your search.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted scenarios appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-sliders-horizontal" title="No scenarios yet">
                    What if your expenses rise 10%? What if you prepay ₹50,000 on a loan? Start from your last 3 months and see the projection.
                    @can('simulator.create')<x-slot:action><x-button :href="route('workspace.simulator.create')" icon="icon-plus">New scenario</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-section>
    @else
        <div class="row g-3 mb-3">
            @foreach ($scenarios as $s)
                @php $r = (array) $s->results; $final = $r['scenario']['final'] ?? null; $current = $r['current']['final'] ?? null; @endphp
                <div class="col-md-6 col-xl-4">
                    <div class="pmm-card pmm-card-body pmm-holding-card">
                        <div class="pmm-holding-head">
                            <div class="min-w-0">
                                @if ($bin)<div class="pmm-holding-name">{{ $s->name }}</div>@else<a class="pmm-holding-name" href="{{ route('workspace.simulator.show', $s->id) }}">{{ $s->name }}</a>@endif
                                <div class="pmm-cell-sub">{{ $s->assumptions['months'] ?? '' }} months · run {{ \App\View\Display::dateTime($s->last_run_at) }}</div>
                            </div>
                            <x-badge tone="info" icon="icon-flask-conical">Hypothetical</x-badge>
                        </div>
                        @if ($final && $current)
                            <div class="pmm-budget-figures">
                                <div class="fs-sm text-muted">Projected net worth at the end</div>
                                <div><span class="pmm-budget-spent"><x-money :amount="$final['net_worth']" /></span></div>
                                <div class="fs-sm">{{ Money::format(Money::subtract($final['net_worth'], $current['net_worth']), true) }} compared with the current path</div>
                            </div>
                        @endif
                        <div class="d-flex align-items-center justify-content-end mt-auto">
                            @if ($bin)
                                @include('workspace._bin-actions', ['module' => 'simulator', 'key' => $s->id, 'name' => $s->name,
                                    'restore' => route('workspace.simulator.restore', $s->id), 'force' => route('workspace.simulator.force-delete', $s->id)])
                            @else
                                <x-dropdown-actions :label="'Actions for '.$s->name">
                                    <x-dropdown-item :href="route('workspace.simulator.show', $s->id)" icon="icon-eye">View</x-dropdown-item>
                                    @can('simulator.edit')<x-dropdown-item :href="route('workspace.simulator.edit', $s->id)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                                </x-dropdown-actions>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="pmm-table-footer pmm-card"><x-table.pagination :paginator="$scenarios" /></div>
    @endif
</x-layouts.app>
