{{--
    Budget details: one period at a time (the current one by default; earlier periods of a repeating budget can
    be opened, worked out live), each category's spending with its progress, and the stored history of ended
    periods. Spending = completed expenses (split parts counted by category) minus refunds in the period.
--}}
@php
    $b = $budget;
    $f = $figures;
    $threshold = $b->alert_threshold_percent ?? 100;
@endphp
<x-layouts.app :title="$b->name">
    <x-page-header :title="$b->name" :breadcrumbs="[['label' => 'Budgets', 'href' => route('workspace.budgets.index')], ['label' => $b->reference]]"
        :subtitle="$typeLabel.($b->repeats && $b->period_type !== 'custom' ? ', repeats' : ', one period').($b->alert_threshold_percent ? ' · alert at '.$b->alert_threshold_percent.'%' : ' · no alerts')">
        <x-slot:actions>
            @can('budgets.edit')<x-button :href="route('workspace.budgets.edit', $b->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
            @can('budgets.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-budget">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="pmm-card pmm-card-body mb-3 d-flex flex-wrap align-items-center gap-2 justify-content-between">
        <div class="d-flex align-items-center gap-2">
            @if ($previous)
                <x-button :href="route('workspace.budgets.show', [$b->reference, 'period' => $previous->start])" variant="default" size="sm" icon="icon-chevron-left">{{ $previous->label }}</x-button>
            @endif
        </div>
        <div class="text-center">
            <div class="fw-semibold fs-lg">{{ $period->label }}</div>
            <div class="fs-sm text-muted">{{ $period->range() }} · {{ ['current' => 'current period', 'upcoming' => 'not started yet', 'ended' => 'ended'][$state] }}</div>
        </div>
        <div class="d-flex align-items-center gap-2">
            @if ($next)
                <x-button :href="route('workspace.budgets.show', [$b->reference, 'period' => $next->start])" variant="default" size="sm">{{ $next->label }} <i class="icon-chevron-right" aria-hidden="true"></i></x-button>
            @endif
        </div>
    </div>

    @if ($b->status === 'archived')
        <x-alert tone="secondary">This budget is archived: it sends no alerts. Its history is kept.</x-alert>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Limit" icon="icon-target" tone="primary"><x-money :amount="$f['limit']" /><x-slot:foot>{{ $b->total_limit !== null ? 'Total limit' : 'Sum of the categories' }}</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Spent" icon="icon-arrow-up-right" tone="expense"><x-money :amount="$f['spent']" /><x-slot:foot>Net of refunds; completed entries only</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card :label="$f['over'] ? 'Over the limit' : 'Remaining'" icon="icon-wallet" :tone="$f['over'] ? 'expense' : 'income'"><x-money :amount="$f['over'] ? \App\Support\Money::negate($f['remaining']) : $f['remaining']" /><x-slot:foot>{{ $f['over'] ? 'Spending passed the limit' : 'Left to spend' }}</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Used" icon="icon-chart-pie" tone="primary"><span>{{ $f['progress'] }}%</span><x-slot:foot><x-progress kind="budget" :value="$f['bar']" :threshold="$threshold" :text="''" label="Share of the limit used" /></x-slot:foot></x-stat-card></div>
    </div>

    @if ($f['lines'])
        <x-section title="Categories" subtitle="A main category includes its subcategories.">
            <div class="table-responsive">
                <table class="table pmm-table pmm-table-plain mb-0">
                    <thead><tr><th scope="col">Category</th><th scope="col" class="text-end">Limit</th><th scope="col" class="text-end">Spent</th><th scope="col" class="text-end">Remaining</th><th scope="col" style="min-width:12rem">Used</th></tr></thead>
                    <tbody>
                        @foreach ($f['lines'] as $line)
                            <tr>
                                <td class="pmm-cell-title">
                                    @can('transactions.view')
                                        <a href="{{ route('workspace.transactions.index', ['category' => $line['category_id'], 'from' => $period->start, 'to' => $period->end]) }}">{{ $line['name'] }}</a>
                                    @else
                                        {{ $line['name'] }}
                                    @endcan
                                </td>
                                <td class="text-end text-nowrap">{{ \App\Support\Money::format($line['limit']) }}</td>
                                <td class="text-end text-nowrap">{{ \App\Support\Money::format($line['spent']) }}</td>
                                <td @class(['text-end text-nowrap', 'text-expense fw-semibold' => $line['over']])>{{ \App\Support\Money::format($line['remaining']) }}</td>
                                <td><x-progress kind="budget" :value="$line['bar']" :text="$line['progress'].'%'" :threshold="$threshold" :label="'Used '.$line['progress'].'% of '.$line['name']" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-section>
    @else
        <x-section><p class="mb-0 text-muted">This budget has a total limit only, so it counts all your spending in the period.</p></x-section>
    @endif

    <x-section title="History" class="mt-3" subtitle="Saved when each period ends; later edits to past transactions do not change it.">
        @if ($history->isEmpty())
            <p class="mb-0 text-muted">No period has ended yet.</p>
        @else
            <div class="table-responsive">
                <table class="table pmm-table pmm-table-plain mb-0">
                    <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Limit</th><th scope="col" class="text-end">Spent</th><th scope="col">Result</th></tr></thead>
                    <tbody>
                        @foreach ($history as $h)
                            @php $m = \App\Services\Planning\BudgetFigures::measure((string) $h->limit_total, (string) $h->spent_total); @endphp
                            <tr>
                                <td class="text-nowrap"><a href="{{ route('workspace.budgets.show', [$b->reference, 'period' => $h->period_start]) }}">{{ (new \App\Support\Period((string) $h->period_start, (string) $h->period_end, ''))->range() }}</a></td>
                                <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->limit_total) }}</td>
                                <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->spent_total) }}</td>
                                <td>@if ($m['over'])<x-badge tone="danger">Over by {{ \App\Support\Money::format(\App\Support\Money::negate($m['remaining'])) }}</x-badge>@else<x-badge tone="success">Within · {{ $m['progress'] }}%</x-badge>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-section>

    @can('budgets.delete')
        <x-slot:drawers>
            <x-confirm-modal id="delete-budget" :title="'Delete '.$b->name.'?'" :action="route('workspace.budgets.destroy', $b->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">Its categories and history go with it. Your transactions are not changed. You can restore it.</x-confirm-modal>
        </x-slot:drawers>
    @endcan
</x-layouts.app>
