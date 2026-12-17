{{--
    Smart reports (MRD module 17). Figures come from SmartReport (PeriodTotals and Breakdown); this view only
    shows them. Summary: income and net expense grouped one way. Statement: the period's entries.
--}}
@use('App\Support\Money')
@use('App\Services\Reporting\Breakdown')
@php
    $base = ['kind' => $kind] + ($kind === 'summary' ? ['group' => $group] : []);
    $params = $period->parameters() + ($kind === 'summary' ? ['group' => $group] : []);
    $totals = $kind === 'summary' ? $report['totals'] : $totals;
@endphp
<x-layouts.app title="Smart reports">
    <x-page-header title="Smart reports" subtitle="Income, expenses and savings for any period, grouped the way you choose. Only completed entries count.">
        <x-slot:actions>
            @include('workspace.reports._export', ['module' => 'reports', 'report' => $kind === 'summary' ? 'smart_report_summary' : 'smart_report_statement', 'params' => $params])
        </x-slot:actions>
    </x-page-header>
    @include('workspace.reports._hub')


    <x-section class="mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            {{-- UI review: Summary / Statement as a view switch inside the controls (the Reports tabs sit above). --}}
            <div>
                <span class="form-label d-block fs-xs mb-1" id="rp-view-label">View</span>
                <div class="pmm-segmented" role="group" aria-labelledby="rp-view-label">
                    @foreach (\App\Services\Reporting\SmartReport::KINDS as $key => $label)
                        <a href="{{ route('workspace.reports', ['kind' => $key] + $period->parameters()) }}" @class(['btn', 'active' => $kind === $key]) aria-pressed="{{ $kind === $key ? 'true' : 'false' }}">
                            <i class="{{ $key === 'summary' ? 'icon-chart-pie' : 'icon-list' }} me-1" aria-hidden="true"></i>{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            @include('workspace.reports._period', ['period' => $period, 'route' => 'workspace.reports', 'keep' => $base])
            @if ($kind === 'summary')
                <form method="GET" action="{{ route('workspace.reports') }}" class="d-flex align-items-end gap-2">
                    @foreach ($period->parameters() + ['kind' => 'summary'] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <div>
                        <label class="form-label d-block fs-xs mb-1" for="rp-group">Group by</label>
                        <select id="rp-group" name="group" class="form-select form-select-sm w-auto" data-auto-submit>
                            @foreach (Breakdown::DIMENSIONS as $key => $label)<option value="{{ $key }}" @selected($group === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <noscript><x-button type="submit" variant="default" size="sm">Group</x-button></noscript>
                </form>
            @endif
        </div>
    </x-section>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card label="Income" icon="icon-trending-up" tone="income">{{ Money::format($totals['income']) }}</x-stat-card></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Expenses" icon="icon-trending-down" tone="expense">{{ Money::format($totals['expense']) }}<x-slot:foot>Gross {{ Money::format($totals['gross_expense']) }} − refunds {{ Money::format($totals['refunds']) }}</x-slot:foot></x-stat-card></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Savings" icon="icon-piggy-bank" :tone="Money::isNegative($totals['net']) ? 'expense' : 'info'"><x-money :amount="$totals['net']" /><x-slot:foot>Income − expenses</x-slot:foot></x-stat-card></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Pending entries" icon="icon-hourglass" tone="warning">{{ $totals['pending'] }}<x-slot:foot>Not counted until completed</x-slot:foot></x-stat-card></div>
    </div>

    @if ($kind === 'summary')
        @php $by = strtolower(Breakdown::DIMENSIONS[$report['dimension']]); @endphp
        <div class="row g-3">
            <div class="col-xl-6">
                <x-section :title="'Expenses by '.$by" subtitle="Net of refunds. The rows add up to the expense total.">
                    @if ($report['expense'] !== [] && count(array_filter($report['expense'], fn ($r) => Money::isNegative($r['amount']))) === 0)
                        @php $top = array_slice($report['expense'], 0, 8); @endphp
                        <x-chart id="report-expense" :config="['type' => 'doughnut', 'data' => ['labels' => array_column($top, 'name'), 'datasets' => [['label' => 'Net expense', 'data' => array_map(fn ($r) => (float) $r['amount'], $top)]]], 'options' => ['cutout' => '60%']]" :label="'Expenses by '.$by" :height="220" class="mb-3" />
                    @endif
                    @include('workspace.reports._breakdown', ['rows' => $report['expense'], 'label' => Breakdown::DIMENSIONS[$report['dimension']], 'empty' => 'No expenses in this period.'])
                </x-section>
            </div>
            <div class="col-xl-6">
                <x-section :title="'Income by '.$by" subtitle="The rows add up to the income total.">
                    @include('workspace.reports._breakdown', ['rows' => $report['income'], 'label' => Breakdown::DIMENSIONS[$report['dimension']], 'empty' => 'No income in this period.'])
                </x-section>
            </div>
        </div>
    @else
        <x-table label="Statement" title="Statement" :subtitle="'Completed and pending entries in '.$period->period->label.', oldest first. Pending entries never count.'" :empty="$statement->isEmpty()" :compact="true">
            <x-slot:head>
                <th scope="col">Date</th><th scope="col">Description</th><th scope="col">Category</th><th scope="col">Account or card</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="text-end">Amount</th>
            </x-slot:head>
            @foreach ($statement as $line)
                <tr>
                    <td data-label="Date" class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($line['date'])->format('j M Y, h:i A') }}</td>
                    <td data-label="Description"><a class="pmm-cell-title" href="{{ route('workspace.transactions.show', $line['reference']) }}">{{ $line['description'] ?: $line['type'] }}</a>
                        <div class="pmm-cell-sub"><span class="ref">{{ $line['reference'] }}</span>@if ($line['contact']) · {{ $line['contact'] }}@endif</div></td>
                    <td data-label="Category">{{ $line['category'] ?: '—' }}</td>
                    <td data-label="Account or card">{{ $line['holding'] ?: '—' }}</td>
                    <td data-label="Type"><x-txn-type-badge :type="$line['type_value']" /></td>
                    <td data-label="Status"><x-status-badge :status="strtolower($line['status'])" /></td>
                    <td data-label="Amount" class="text-end text-nowrap"><x-money :amount="$line['amount']" :type="$line['type_value']" /></td>
                </tr>
            @endforeach
            <x-slot:emptyState><x-state kind="empty" icon="icon-list" title="No entries">Nothing was recorded in this period.</x-state></x-slot:emptyState>
            <x-slot:footer><x-table.pagination :paginator="$statement" /></x-slot:footer>
        </x-table>
    @endif
</x-layouts.app>
