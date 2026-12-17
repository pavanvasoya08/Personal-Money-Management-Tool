{{--
    Transactions (prototype: Transactions list). KPIs are the completed income and expenses of the chosen period
    (month, financial-year quarter, financial year or calendar year) in the user's timezone; transfers never
    count as either. The list is filtered and sorted on the server.
--}}
<x-layouts.app title="Transactions">
    <x-page-header title="Transactions" subtitle="Only completed entries change balances and totals.">
        @can('transactions.create')
            {{-- On phones the header's + Add menu covers Transfer, Income and Expense (UI review). --}}
            <x-slot:actions>
                <x-button :href="route('workspace.transactions.import.create')" variant="default" class="pmm-phone-keep">Import</x-button>
                <x-button :href="route('workspace.transactions.create', ['type' => 'transfer'])" class="d-none d-md-inline-flex" variant="default" icon="icon-arrow-left-right">Transfer</x-button>
                <x-button :href="route('workspace.transactions.create', ['type' => 'income'])" class="d-none d-md-inline-flex" variant="default" icon="icon-plus">Income</x-button>
                <x-button :href="route('workspace.transactions.create', ['type' => 'expense'])" class="d-none d-md-inline-flex" icon="icon-minus">Expense</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @unless ($bin)
        <form method="GET" class="d-flex flex-wrap align-items-center gap-2 mb-2" aria-label="Summary period">
            @foreach (request()->except(['summary', 'page']) as $key => $value)
                @if (is_string($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            <span class="fs-sm text-muted">Summary for</span>
            <select name="summary" class="form-select w-auto" aria-label="Summary period" data-auto-submit>
                @foreach (\App\Http\Controllers\Workspace\TransactionsController::SUMMARY_PERIODS as $value => $label)
                    <option value="{{ $value }}" @selected($summary === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <span class="fs-sm text-muted">{{ $month['label'] }} · {{ (new \App\Support\Period($month['from'], $month['to'], ''))->range() }}</span>
            <noscript><button type="submit" class="btn btn-default btn-sm">Show</button></noscript>
        </form>
        {{-- Phones: the four figures as a 2×2 grid (UI review). --}}
        <div class="row g-2 g-sm-3 mb-3 pmm-kpi-grid">
            <div class="col-6 col-xl-3">
                <x-stat-card label="Money in" tone="income"><x-money :amount="$totals['income']" />
                    <x-slot:foot>{{ $month['label'] }}</x-slot:foot>
                </x-stat-card>
            </div>
            <div class="col-6 col-xl-3">
                <x-stat-card label="Money out" tone="expense"><x-money :amount="$totals['expense']" />
                    <x-slot:foot>{{ $month['label'] }}{{ \App\Support\Money::compare($totals['refunds'], '0') > 0 ? ' · after '.\App\Support\Money::format($totals['refunds']).' of refunds' : '' }}</x-slot:foot>
                </x-stat-card>
            </div>
            <div class="col-6 col-xl-3">
                <x-stat-card label="Net"><x-money :amount="$totals['net']" :signed="true" />
                    <x-slot:foot>in minus out</x-slot:foot>
                </x-stat-card>
            </div>
            <div class="col-6 col-xl-3">
                <x-stat-card label="Transactions">{{ $entries }}
                    <x-slot:foot>{{ $totals['pending'] > 0 ? $totals['pending'].' pending, not counted yet' : $month['label'] }}</x-slot:foot>
                </x-stat-card>
            </div>
        </div>
    @endunless

    @include('workspace._bin-note')

    <x-table label="Transactions" :empty="$transactions->isEmpty()" class="pmm-txn-list">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.transactions.index', 'label' => 'All transactions', 'module' => 'transactions'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search description, notes or reference…" :keep="['sort', 'dir', 'per_page', 'view', 'holding', 'category', 'tag', 'contact', 'method', 'from', 'to', 'min', 'max']">
                <select name="type" class="form-select w-auto" aria-label="Type" data-auto-submit>
                    <option value="">Type: All</option>
                    @foreach (\App\Services\Finance\TransactionTypeRules::LIST_TYPES as $type)
                        <option value="{{ $type }}" @selected($filters['type'] === $type)>{{ \App\Enums\TransactionType::from($type)->label() }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    @foreach (array_keys(\App\Services\Finance\TransactionTypeRules::STATUSES) as $status)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-default" data-bs-toggle="offcanvas" data-bs-target="#txn-filters">
                    <i class="icon-sliders-horizontal" aria-hidden="true"></i><span>More filters</span>
                    @php $more = count(array_filter(\Illuminate\Support\Arr::only($filters, ['holding', 'category', 'tag', 'contact', 'method', 'from', 'to', 'min', 'max']))); @endphp
                    @if ($more)<span class="badge text-bg-primary ms-1">{{ $more }}</span>@endif
                </button>
                @if ($activeFilters)
                    <a class="btn btn-plain" href="{{ route('workspace.transactions.index', $bin ? ['view' => 'deleted'] : []) }}">Clear</a>
                @endif
            </x-table.toolbar>
            @php
                $holdingLabel = collect($holdingOptions)->flatten(1)->firstWhere('value', $filters['holding'])['label'] ?? null;
                $categoryLabel = collect($categoryOptions)->firstWhere('value', $filters['category'])['label'] ?? null;
                $money = fn ($v) => $v !== null ? \App\Support\Money::format($v) : null;
            @endphp
            {{-- Active filters (left) and the export of exactly this list (right), on their own row under the toolbar. --}}
            <div class="pmm-table-subbar">
                <x-table.active-filters :chips="[
                    ['q', 'Search', $filters['q']],
                    ['type', 'Type', $filters['type'] ? \App\Enums\TransactionType::from($filters['type'])->label() : null],
                    ['status', 'Status', $filters['status'] ? ucfirst($filters['status']) : null],
                    ['holding', 'Account or card', $holdingLabel],
                    ['category', 'Category', $categoryLabel ? trim(str_replace('—', '', $categoryLabel)) : null],
                    ['tag', 'Tag', $filters['tag']],
                    ['contact', 'Payee or payer', $contactOptions[$filters['contact']] ?? null],
                    ['method', 'Method', $methodOptions[$filters['method']] ?? null],
                    ['from', 'From', $filters['from'] ? \App\View\Display::calendarDate($filters['from']) : null],
                    ['to', 'To', $filters['to'] ? \App\View\Display::calendarDate($filters['to']) : null],
                    ['min', 'Amount from', $money($filters['min'])],
                    ['max', 'Amount to', $money($filters['max'])],
                ]" />
                @unless ($bin)
                    {{-- Phase 15: direct export of exactly what this list shows (its filters), CSV / Excel / PDF. --}}
                    @include('workspace.reports._export', ['module' => 'transactions', 'report' => 'transactions', 'params' => array_filter($filters, fn ($v) => $v !== null && $v !== '')])
                @endunless
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <x-table.sort column="date">Date</x-table.sort>
            <th scope="col">Transaction</th>
            <th scope="col">Type</th>
            <th scope="col">Account</th>
            <x-table.sort column="amount" align="end">Amount</x-table.sort>
            @if ($running !== null)<th scope="col" class="text-end">Balance after <x-term name="current_balance" /></th>@endif
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($transactions as $transaction)
            @include('workspace.transactions._row', ['transaction' => $transaction, 'balanceAfter' => $running[$transaction->id] ?? null, 'showBalance' => $running !== null])
        @endforeach
        <x-slot:emptyState>
            @if ($activeFilters)
                <x-state kind="no-results">No transactions match these filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted transactions appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-arrow-left-right" title="No transactions yet">
                    Record your first income or expense. You need at least one account first.
                    @can('transactions.create')<x-slot:action><x-button :href="route('workspace.transactions.create')" icon="icon-plus">Add transaction</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$transactions" /></x-slot:footer>
    </x-table>

    <x-slot:drawers>
        <x-drawer id="txn-filters" title="Filter transactions">
            <form method="GET" action="{{ route('workspace.transactions.index') }}" id="txn-filter-form">
                @foreach (['q', 'type', 'status', 'sort', 'dir', 'per_page', 'view'] as $keep)
                    @if (request()->filled($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
                @endforeach
                <div class="row g-2 mb-3">
                    <x-form.input type="date" name="from" label="From" :value="$filters['from']" col="col-6" />
                    <x-form.input type="date" name="to" label="To" :value="$filters['to']" col="col-6" />
                </div>
                <x-form.select name="holding" label="Account or card" placeholder="Any">
                    @foreach ($holdingOptions as $group => $options)
                        @if ($options)
                            <optgroup label="{{ $group }}">
                                @foreach ($options as $option)<option value="{{ $option['value'] }}" @selected($filters['holding'] === $option['value'])>{{ $option['label'] }}</option>@endforeach
                            </optgroup>
                        @endif
                    @endforeach
                </x-form.select>
                <x-form.select name="category" label="Category" placeholder="Any">
                    @foreach (['expense' => 'Expense', 'income' => 'Income'] as $kind => $kindLabel)
                        <optgroup label="{{ $kindLabel }}">
                            @foreach ($categoryOptions as $option)
                                @if ($option['kind'] === $kind)<option value="{{ $option['value'] }}" @selected($filters['category'] === $option['value'])>{{ $option['label'] }}</option>@endif
                            @endforeach
                        </optgroup>
                    @endforeach
                </x-form.select>
                @if ($tagOptions !== [])
                    <x-form.select name="tag" label="Tag" :options="$tagOptions" :value="$filters['tag']" placeholder="Any" />
                @endif
                <x-form.select name="contact" label="Payee or payer" :options="$contactOptions" :value="$filters['contact']" placeholder="Any" />
                <x-form.select name="method" label="Payment method" :options="$methodOptions" :value="$filters['method']" placeholder="Any" />
                <div class="row g-2">
                    <x-form.currency name="min" label="Amount from" :value="$filters['min']" col="col-6" />
                    <x-form.currency name="max" label="Amount to" :value="$filters['max']" col="col-6" />
                </div>
            </form>
            <x-slot:footer>
                <a class="btn btn-default" href="{{ route('workspace.transactions.index', $bin ? ['view' => 'deleted'] : []) }}">Reset</a>
                <button type="submit" form="txn-filter-form" class="btn btn-primary">Apply filters</button>
            </x-slot:footer>
        </x-drawer>
    </x-slot:drawers>
</x-layouts.app>
