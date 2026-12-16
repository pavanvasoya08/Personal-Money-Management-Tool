{{--
    Annual financial review (MRD Part 17), calculated live by AnnualReview. Presentation only.
--}}
@use('App\Support\Money')
@use('App\View\Display')
@use('App\Services\Reporting\AnnualReview')
@php
    $p = $year['period']; $nw = $r['net_worth'];
    $params = ['type' => $year['type'], 'year' => (string) $year['start_year']];
    $nav = fn (int $y) => route('workspace.annual-review', ['type' => $year['type'], 'year' => $y]);
@endphp
<x-layouts.app title="Annual review">
    <x-page-header title="Annual financial review" :subtitle="$p->label.' · '.$p->range().($r['running'] ? ' · so far, up to today' : '')">
        <x-slot:actions>
            @include('workspace.reports._export', ['module' => 'annual_review', 'report' => 'annual_review', 'params' => $params])
        </x-slot:actions>
    </x-page-header>
    @include('workspace.reports._hub')

    <x-section class="mb-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div class="pmm-segmented" role="group" aria-label="Year type">
                @foreach (AnnualReview::TYPES as $key => $label)
                    <a href="{{ route('workspace.annual-review', ['type' => $key]) }}" @class(['btn', 'active' => $year['type'] === $key]) aria-pressed="{{ $year['type'] === $key ? 'true' : 'false' }}">{{ $label }}</a>
                @endforeach
            </div>
            <div class="d-flex align-items-center gap-2">
                <x-icon-button :href="$nav($year['start_year'] - 1)" icon="icon-chevron-left" label="Previous year" />
                <span class="fw-semibold">{{ $p->label }}</span>
                <x-icon-button :href="$nav($year['start_year'] + 1)" icon="icon-chevron-right" label="Next year" />
            </div>
        </div>
    </x-section>

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Income" icon="icon-trending-up" tone="income">{{ Money::format($r['totals']['income']) }}</x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Expenses" icon="icon-trending-down" tone="expense">{{ Money::format($r['totals']['expense']) }}<x-slot:foot>Net of refunds</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Savings" icon="icon-piggy-bank" :tone="Money::isNegative($r['totals']['net']) ? 'expense' : 'info'"><x-money :amount="$r['totals']['net']" /></x-stat-card></div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Change in net worth" icon="icon-scale" :tone="Money::isNegative($nw['change']) ? 'expense' : 'primary'"><x-money :amount="$nw['change']" :signed="true" />
                <x-slot:foot>{{ Money::format($nw['start']) }} → {{ Money::format($nw['end']) }}</x-slot:foot></x-stat-card>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <x-section title="Month by month">
                <x-chart id="review-months" :config="AnnualReview::chart($r)" :label="'Income, net expense and savings by month, '.$p->label" :height="280" />
                <details class="mt-2">
                    <summary class="fs-sm text-muted">Show the figures</summary>
                    <div class="table-responsive mt-2">
                        <table class="table table-sm mb-0">
                            <thead><tr><th scope="col">Month</th><th scope="col" class="text-end">Income</th><th scope="col" class="text-end">Net expense</th><th scope="col" class="text-end">Savings</th></tr></thead>
                            <tbody>@foreach ($r['months'] as $mo)<tr @class(['text-muted' => $mo['future']])><td>{{ $mo['label'] }}</td><td class="text-end">{{ Money::format($mo['income']) }}</td><td class="text-end">{{ Money::format($mo['expense']) }}</td><td class="text-end"><x-money :amount="$mo['savings']" /></td></tr>@endforeach</tbody>
                        </table>
                    </div>
                </details>
            </x-section>
        </div>
        <div class="col-xl-4">
            <x-section title="Net worth (tracked accounts)" subtitle="Worked out from your records as they stood on each date.">
                <ul class="list-unstyled mb-0 pmm-figure-list">
                    <li><span>Start <span class="pmm-cell-sub">End of {{ Display::calendarDate($nw['start_date']) }}</span></span><x-money :amount="$nw['start']" /></li>
                    <li><span>{{ $r['running'] ? 'Today' : 'End' }} <span class="pmm-cell-sub">End of {{ Display::calendarDate($nw['end_date']) }}</span></span><x-money :amount="$nw['end']" /></li>
                    <li><span>Assets</span><span>{{ Money::format($nw['assets_start']) }} → {{ Money::format($nw['assets_end']) }}</span></li>
                    <li><span>Liabilities</span><span>{{ Money::format($nw['liabilities_start']) }} → {{ Money::format($nw['liabilities_end']) }}</span></li>
                </ul>
            </x-section>
            <x-section title="Debt and interest" class="mt-3">
                <ul class="list-unstyled mb-0 pmm-figure-list">
                    <li><span>Debt paid down <span class="pmm-cell-sub">Principal of loan and EMI payments</span></span><span class="fw-semibold">{{ Money::format($r['debt']['principal']) }}</span></li>
                    <li><span>Interest paid</span><span class="fw-semibold">{{ Money::format($r['debt']['interest']) }}</span></li>
                    <li><span>Loan fees paid</span><span class="fw-semibold">{{ Money::format($r['debt']['fees']) }}</span></li>
                    <li><span>Interest received</span><span class="fw-semibold">{{ Money::format($r['debt']['interest_received']) }}</span></li>
                </ul>
            </x-section>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7"><x-section title="Top expense categories">@include('workspace.reports._breakdown', ['rows' => $r['expense_categories'], 'label' => 'Category', 'empty' => 'No expenses this year.'])</x-section></div>
        <div class="col-lg-5"><x-section title="Top income categories">@include('workspace.reports._breakdown', ['rows' => $r['income_categories'], 'label' => 'Category', 'empty' => 'No income this year.'])</x-section></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <x-section title="Goals" :subtitle="'Saved by '.Display::calendarDate($r['as_of'])">
                @forelse ($r['goals'] as $g)
                    <div class="py-2">
                        <div class="d-flex justify-content-between gap-2"><a class="pmm-cell-title text-truncate" href="{{ route('workspace.goals.show', $g['reference']) }}">{{ $g['name'] }}</a><span class="fs-sm text-nowrap">{{ Money::format($g['saved']) }} of {{ Money::format($g['target']) }}</span></div>
                        <x-progress :value="$g['bar']" :text="$g['progress'].'%'" :label="$g['name'].' progress'" />
                        <div class="pmm-cell-sub">Added this year: {{ Money::format($g['added']) }}</div>
                    </div>
                @empty
                    <p class="text-muted mb-0">No goals in this year.</p>
                @endforelse
            </x-section>
        </div>
        <div class="col-lg-7">
            <x-section title="Budgets" subtitle="Each budget period inside the year. Budgets are never added together.">
                @forelse ($r['budgets'] as $b)
                    <details class="pmm-review-budget" @if ($loop->first) open @endif>
                        <summary><span class="fw-semibold">{{ $b['name'] }}</span> <span class="fs-sm text-muted">· {{ count($b['periods']) }} {{ \Illuminate\Support\Str::plural('period', count($b['periods'])) }}, {{ $b['over'] }} over the limit</span></summary>
                        <div class="table-responsive">
                            <table class="table table-sm mb-2">
                                <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Limit</th><th scope="col" class="text-end">Spent</th><th scope="col" class="text-end">Remaining</th></tr></thead>
                                <tbody>@foreach ($b['periods'] as $bp)<tr><td>{{ $bp['label'] }}@if ($bp['current']) <x-badge tone="live">Current</x-badge>@endif</td><td class="text-end">{{ Money::format($bp['limit']) }}</td><td class="text-end">{{ Money::format($bp['spent']) }}</td><td class="text-end"><x-money :amount="$bp['remaining']" /></td></tr>@endforeach</tbody>
                            </table>
                        </div>
                    </details>
                @empty
                    <p class="text-muted mb-0">No budget periods in this year.</p>
                @endforelse
            </x-section>
        </div>
    </div>
</x-layouts.app>
