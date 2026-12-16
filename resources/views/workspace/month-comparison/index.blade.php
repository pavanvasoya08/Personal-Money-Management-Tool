{{--
    Month-to-month comparison (MRD Part 17). change = this month − comparison month; % change = change ÷
    |comparison month| × 100, "new" when the comparison month is 0. Figures from MonthComparison.
--}}
@use('App\Support\Money')
@php
    $m = $c['month']; $w = $c['with'];
    $params = ['month' => substr($m->start, 0, 7), 'with' => substr($w->start, 0, 7), 'group' => $c['dimension']];
    // For expenses a fall is good news; for income and savings a rise is.
    $tone = fn (string $change, bool $lowerIsBetter) => Money::compare($change, '0') === 0 ? 'text-muted' : ((Money::isNegative($change) xor $lowerIsBetter) ? 'text-expense' : 'text-income');
@endphp
<x-layouts.app title="Month-to-month comparison">
    <x-page-header title="Month-to-month comparison" subtitle="How one month compares with another: income, expenses, savings, categories and activity.">
        <x-slot:actions>
            @include('workspace.reports._export', ['module' => 'month_comparison', 'report' => 'month_comparison', 'params' => $params])
        </x-slot:actions>
    </x-page-header>
    @include('workspace.reports._hub')

    <x-section class="mb-3">
        <form method="GET" action="{{ route('workspace.month-comparison') }}" class="d-flex flex-wrap align-items-end gap-2">
            <div><label class="form-label d-block fs-xs mb-1" for="mc-month">Month</label><input id="mc-month" type="month" name="month" value="{{ $params['month'] }}" class="form-control form-control-sm" required></div>
            <div><label class="form-label d-block fs-xs mb-1" for="mc-with">Compared with</label><input id="mc-with" type="month" name="with" value="{{ $params['with'] }}" class="form-control form-control-sm" required></div>
            <div><label class="form-label d-block fs-xs mb-1" for="mc-group">Categories</label>
                <select id="mc-group" name="group" class="form-select form-select-sm w-auto">
                    <option value="category" @selected($c['dimension'] === 'category')>Main categories</option>
                    <option value="subcategory" @selected($c['dimension'] === 'subcategory')>Subcategories</option>
                </select></div>
            <x-button type="submit" variant="default" size="sm" icon="icon-refresh-cw">Compare</x-button>
        </form>
    </x-section>

    <div class="row g-3 mb-3">
        @foreach ($c['totals'] as $key => $row)
            <div class="col-md-4">
                <x-stat-card :label="$row['name'].' · '.$m->label" :icon="['income' => 'icon-trending-up', 'expense' => 'icon-trending-down', 'savings' => 'icon-piggy-bank'][$key]" :tone="['income' => 'income', 'expense' => 'expense', 'savings' => 'info'][$key]">
                    <x-money :amount="$row['current']" />
                    <x-slot:foot>
                        <span class="{{ $tone($row['change'], $key === 'expense') }} fw-semibold">{{ Money::format($row['change'], true) }} ({{ $row['percent'] === null ? 'new' : ($row['percent'] > 0 ? '+' : '').$row['percent'].'%' }})</span>
                        vs {{ Money::format($row['previous']) }} in {{ $w->label }}
                    </x-slot:foot>
                </x-stat-card>
            </div>
        @endforeach
    </div>

    @foreach (['expense' => ['Expenses by category', true], 'income' => ['Income by category', false]] as $kind => [$title, $lowerIsBetter])
        <x-section :title="$title" :subtitle="$kind === 'expense' ? 'Net of refunds. Every category used in either month is listed.' : 'Every category used in either month is listed.'" class="mb-3">
            @if ($c[$kind] === [])
                <p class="text-muted mb-0">Nothing in either month.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th scope="col">Category</th><th scope="col" class="text-end">{{ $m->label }}</th><th scope="col" class="text-end">{{ $w->label }}</th><th scope="col" class="text-end">Change</th><th scope="col" class="text-end">Change %</th></tr></thead>
                        <tbody>
                            @foreach ($c[$kind] as $row)
                                <tr>
                                    <td>{{ $row['name'] }}</td>
                                    <td class="text-end text-nowrap">{{ Money::format($row['current']) }}</td>
                                    <td class="text-end text-nowrap">{{ Money::format($row['previous']) }}</td>
                                    <td class="text-end text-nowrap {{ $tone($row['change'], $lowerIsBetter) }}">{{ Money::format($row['change'], true) }}</td>
                                    <td class="text-end text-nowrap">{{ $row['percent'] === null ? 'new' : ($row['percent'] > 0 ? '+' : '').$row['percent'].'%' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-section>
    @endforeach

    <x-section title="Financial activity" subtitle="Number of entries recorded in each month.">
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead><tr><th scope="col">Entries</th><th scope="col" class="text-end">{{ $m->label }}</th><th scope="col" class="text-end">{{ $w->label }}</th><th scope="col" class="text-end">Change</th></tr></thead>
                <tbody>
                    @foreach ($c['activity'] as $row)
                        <tr><td>{{ $row['name'] }}</td><td class="text-end">{{ $row['current'] }}</td><td class="text-end">{{ $row['previous'] }}</td><td class="text-end">{{ $row['change'] > 0 ? '+' : '' }}{{ $row['change'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-section>
</x-layouts.app>
