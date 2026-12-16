{{--
    One What If scenario: the stored assumptions and projection against the current path (no changes). All
    figures are hypothetical and stored only in the scenario.
--}}
@use('App\Support\Money')
@use('App\View\Display')
@use('App\Services\Simulator\WhatIfSimulator')
@php
    $r = (array) $scenario->results; $s = $r['scenario']; $c = $r['current']; $b = (array) $scenario->baseline; $as = (array) $scenario->assumptions;
    $diff = fn (string $a, string $z) => Money::format(Money::subtract($a, $z), true);
    $pct = fn ($x) => (float) $x === 0.0 ? null : ((float) $x > 0 ? '+' : '').$x.'%';
@endphp
<x-layouts.app :title="$scenario->name">
    <x-page-header :title="$scenario->name" :subtitle="'Hypothetical projection for '.$as['months'].' months, from your real figures on '.Display::calendarDate($b['taken_on']).'.'"
        :breadcrumbs="[['label' => 'What If simulator', 'href' => route('workspace.simulator.index')], ['label' => $scenario->name]]">
        <x-slot:actions>
            @include('workspace.reports._export', ['module' => 'simulator', 'report' => 'what_if_scenario', 'params' => ['scenario' => $scenario->id]])
            @can('simulator.edit')
                <form method="POST" action="{{ route('workspace.simulator.run', $scenario->id) }}">@csrf<x-button type="submit" variant="default" icon="icon-refresh-cw">Run on today's figures</x-button></form>
                <x-button :href="route('workspace.simulator.edit', $scenario->id)" variant="default" icon="icon-pencil">Edit</x-button>
            @endcan
            @can('simulator.delete')
                <x-button type="button" variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-scenario">Delete</x-button>
                @push('modals')
                    <x-confirm-modal id="delete-scenario" title="Move this scenario to the Recycle Bin?" :action="route('workspace.simulator.destroy', $scenario->id)" method="DELETE" confirm-label="Move to Recycle Bin">You can restore it from the Recycle Bin.</x-confirm-modal>
                @endpush
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-alert tone="info" icon="icon-flask-conical" class="mb-3"><strong>Hypothetical.</strong> These figures exist only in this scenario. Your transactions, balances, budgets, goals and net worth are unchanged.</x-alert>

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Net worth at the end" icon="icon-scale" tone="primary"><x-money :amount="$s['final']['net_worth']" /><x-slot:foot>{{ $diff($s['final']['net_worth'], $c['final']['net_worth']) }} vs current path</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Total savings" icon="icon-piggy-bank" tone="info"><x-money :amount="$s['totals']['savings']" /><x-slot:foot>{{ $diff($s['totals']['savings'], $c['totals']['savings']) }} vs current path</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Cash and bank at the end" icon="icon-wallet" tone="income"><x-money :amount="$s['final']['cash']" /><x-slot:foot>{{ $diff($s['final']['cash'], $c['final']['cash']) }} vs current path</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="EMI interest" icon="icon-percent" tone="expense">{{ Money::format($s['totals']['interest']) }}<x-slot:foot>{{ $diff($s['totals']['interest'], $c['totals']['interest']) }} vs current path</x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <x-section title="Projection" subtitle="Dashed line: where your current averages lead without these changes.">
                <x-chart id="whatif-chart" :config="WhatIfSimulator::chart($r)" :label="'Projected net worth and cash for '.$scenario->name" :height="300" />
                <details class="mt-2">
                    <summary class="fs-sm text-muted">Show the figures month by month</summary>
                    <div class="table-responsive mt-2">
                        <table class="table table-sm mb-0">
                            <thead><tr><th scope="col">Month</th><th scope="col" class="text-end">Income</th><th scope="col" class="text-end">Expenses</th><th scope="col" class="text-end">EMI paid</th><th scope="col" class="text-end">Savings</th><th scope="col" class="text-end">Cash</th><th scope="col" class="text-end">Net worth</th></tr></thead>
                            <tbody>@foreach ($s['months'] as $m)<tr><td>{{ $m['label'] }}</td><td class="text-end">{{ Money::format($m['income']) }}</td><td class="text-end">{{ Money::format($m['expense']) }}</td><td class="text-end">{{ Money::format(Money::add($m['emi_paid'], $m['prepaid'])) }}</td><td class="text-end"><x-money :amount="$m['savings']" /></td><td class="text-end"><x-money :amount="$m['cash']" /></td><td class="text-end"><x-money :amount="$m['net_worth']" /></td></tr>@endforeach</tbody>
                        </table>
                    </div>
                </details>
            </x-section>
        </div>
        <div class="col-xl-4">
            <x-section title="Assumptions">
                <ul class="list-unstyled mb-0 pmm-figure-list">
                    <li><span>Income a month</span><span class="text-end">{{ Money::format($s['monthly']['income']) }}<span class="pmm-cell-sub d-block">{{ collect([$pct($as['income_pct']), Money::compare($as['income_extra'], '0') !== 0 ? Money::format($as['income_extra'], true) : null])->filter()->join(' · ') ?: 'unchanged' }}</span></span></li>
                    <li><span>Expenses a month <span class="pmm-cell-sub">before EMI interest</span></span><span class="text-end">{{ Money::format($s['monthly']['expense']) }}<span class="pmm-cell-sub d-block">{{ collect([$pct($as['expense_pct']), Money::compare($as['expense_extra'], '0') !== 0 ? Money::format($as['expense_extra'], true) : null])->filter()->join(' · ') ?: 'unchanged' }}</span></span></li>
                    @if ($as['prepay_emi'])<li><span>Prepayment <span class="pmm-cell-sub">{{ $as['prepay_emi'] }}, month {{ $as['prepay_month'] }}</span></span><span class="text-end">{{ Money::format($as['prepay_amount']) }}<span class="pmm-cell-sub d-block">{{ WhatIfSimulator::MODES[$as['prepay_mode']] }}</span></span></li>@endif
                    @if ($as['goal'])<li><span>Extra for goal <span class="pmm-cell-sub">{{ $as['goal'] }}</span></span><span>{{ Money::format($as['goal_extra']) }} a month</span></li>@endif
                </ul>
                <p class="fs-xs text-muted mt-2 mb-0">Starting point: {{ Money::format($b['income']) }} income and {{ Money::format($b['expense']) }} expenses a month (average of {{ Display::calendarDate($b['months'][0]) }} – {{ Display::calendarDate($b['months'][1]) }}). Last run {{ Display::dateTime($scenario->last_run_at) }}.</p>
            </x-section>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <x-section title="EMI plans" subtitle="When each plan would be paid off.">
                @forelse ($s['emis'] as $i => $e)
                    @php $cur = $c['emis'][$i] ?? null; @endphp
                    <div class="d-flex justify-content-between gap-2 py-2 border-bottom">
                        <span class="min-w-0"><span class="pmm-cell-title d-block text-truncate">{{ $e['name'] }}</span><span class="ref fs-xs">{{ $e['reference'] }}</span></span>
                        <span class="text-end fs-sm">{{ $e['closes'] ?? 'After '.$as['months'].' months' }}@if ($cur && $cur['closes'] !== $e['closes'])<span class="pmm-cell-sub d-block">current path: {{ $cur['closes'] ?? 'after '.$as['months'].' months' }}</span>@endif</span>
                    </div>
                @empty
                    <p class="text-muted mb-0">No active EMI plans.</p>
                @endforelse
            </x-section>
        </div>
        <div class="col-lg-6">
            <x-section title="Goals" subtitle="When each goal would reach its target.">
                @forelse ($s['goals'] as $i => $g)
                    @php $cur = $c['goals'][$i] ?? null; @endphp
                    <div class="d-flex justify-content-between gap-2 py-2 border-bottom">
                        <span class="min-w-0"><span class="pmm-cell-title d-block text-truncate">{{ $g['name'] }}</span><span class="pmm-cell-sub">{{ Money::format($g['saved']) }} of {{ Money::format($g['target']) }} at the end</span></span>
                        <span class="text-end fs-sm">{{ $g['reached'] ?? 'Not within '.$as['months'].' months' }}@if ($cur && $cur['reached'] !== $g['reached'])<span class="pmm-cell-sub d-block">current path: {{ $cur['reached'] ?? 'not within '.$as['months'].' months' }}</span>@endif</span>
                    </div>
                @empty
                    <p class="text-muted mb-0">No active goals.</p>
                @endforelse
            </x-section>
        </div>
    </div>
</x-layouts.app>
