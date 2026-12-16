{{--
    Expense analytics (MRD module 18). Figures from ExpenseAnalytics (PeriodTotals and Breakdown); presentation only.
--}}
@use('App\Support\Money')
@use('App\Services\Reporting\ExpenseAnalytics')
<x-layouts.app title="Expense analytics">
    <x-page-header title="Expense analytics" subtitle="Where your money went: net expense by category, payment method and account, month by month.">
        <x-slot:actions>
            @include('workspace.reports._export', ['module' => 'analytics', 'report' => 'expense_analytics', 'params' => $period->parameters()])
        </x-slot:actions>
    </x-page-header>
    @include('workspace.reports._hub')

    <x-section class="mb-3">@include('workspace.reports._period', ['period' => $period, 'route' => 'workspace.analytics'])</x-section>

    <div class="row g-3 mb-3">
        <div class="col-sm-4"><x-stat-card label="Net expense" icon="icon-trending-down" tone="expense">{{ Money::format($a['totals']['expense']) }}<x-slot:foot>{{ $period->period->label }}</x-slot:foot></x-stat-card></div>
        <div class="col-sm-4"><x-stat-card label="Expenses before refunds" icon="icon-receipt" tone="warning">{{ Money::format($a['totals']['gross_expense']) }}</x-stat-card></div>
        <div class="col-sm-4"><x-stat-card label="Refunds received" icon="icon-undo-2" tone="income">{{ Money::format($a['totals']['refunds']) }}</x-stat-card></div>
    </div>

    @if ($a['categories'] === [])
        <x-section><x-state kind="empty" icon="icon-chart-column" title="No expenses in this period">Completed expenses appear here, grouped by category.</x-state></x-section>
    @else
        <div class="row g-3 mb-3">
            <div class="col-xl-8">
                <x-section title="Month by month" subtitle="Your top {{ count($a['top']) }} categories; everything else is added together.">
                    <x-chart id="analytics-months" :config="ExpenseAnalytics::chart($a)" label="Net expense by month and category" :height="300" />
                    <details class="mt-2">
                        <summary class="fs-sm text-muted">Show the figures</summary>
                        <div class="table-responsive mt-2">
                            <table class="table table-sm mb-0">
                                <thead><tr><th scope="col">Month</th>@foreach ($a['top'] as $c)<th scope="col" class="text-end">{{ $c['name'] }}</th>@endforeach<th scope="col" class="text-end">Everything else</th><th scope="col" class="text-end">Total</th></tr></thead>
                                <tbody>
                                    @foreach ($a['months'] as $m)
                                        <tr><td>{{ $m['label'] }}</td>@foreach ($a['top'] as $c)<td class="text-end">{{ Money::format($m['categories'][$c['key']]) }}</td>@endforeach<td class="text-end">{{ Money::format($m['other']) }}</td><td class="text-end fw-semibold">{{ Money::format($m['expense']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                </x-section>
            </div>
            <div class="col-xl-4">
                <x-section title="By main category" subtitle="Subcategories are included in their main category.">
                    @include('workspace.reports._breakdown', ['rows' => $a['categories'], 'label' => 'Category'])
                </x-section>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-lg-4"><x-section title="Top subcategories">@include('workspace.reports._breakdown', ['rows' => array_slice($a['subcategories'], 0, 10), 'label' => 'Subcategory'])</x-section></div>
            <div class="col-lg-4"><x-section title="By payment method">@include('workspace.reports._breakdown', ['rows' => $a['methods'], 'label' => 'Payment method'])</x-section></div>
            <div class="col-lg-4"><x-section title="By account or card">@include('workspace.reports._breakdown', ['rows' => $a['holdings'], 'label' => 'Account or card'])</x-section></div>
        </div>

        <x-section title="Largest expenses" subtitle="The amounts as recorded, before any refund.">
            <ul class="list-unstyled mb-0 pmm-figure-list">
                @foreach ($a['largest'] as $t)
                    <li>
                        <span class="min-w-0"><a href="{{ route('workspace.transactions.show', $t->reference) }}" class="d-block text-truncate">{{ $t->description ?: ($t->is_split ? 'Split expense' : ($t->category ?? 'Expense')) }}</a>
                            <span class="pmm-cell-sub"><span class="ref">{{ $t->reference }}</span> · {{ \App\View\Display::date((string) $t->occurred_at) }}@if (! $t->is_split && $t->category) · {{ $t->category }}@endif</span></span>
                        <span class="fw-semibold text-nowrap">{{ Money::format((string) $t->amount) }}</span>
                    </li>
                @endforeach
            </ul>
        </x-section>
    @endif
</x-layouts.app>
