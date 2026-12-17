{{--
    Personal financial dashboard (MRD Part 13). Every figure is calculated on the server by the shared reporting
    services (LifetimeFigures, CurrentPosition, NetWorth, ObligationOverview); this view only presents them.
    Expected amounts (renewals, recurring entries, the subscription estimate) are labelled as expected and never
    mixed with actual figures.
--}}
@use('App\Support\Money')
@use('App\View\Display')
@use('App\Services\Reporting\LifetimeFigures')
@php
    $o = $overview; $w = $o['waiting']; $l = $lifetime; $p = $position; $worth = $p['net_worth'];
@endphp
<x-layouts.app title="Dashboard">
    <x-page-header :title="'Welcome, '.\Illuminate\Support\Str::before($user->full_name, ' ')" subtitle="Your private financial workspace. Only you can see it.">
    </x-page-header>

    {{-- UX-005: first steps, until an account and a first transaction exist (worked out from your records). --}}
    @if ($steps)
        <x-section title="Start here" subtitle="A few steps to set up your money. Everything else can wait." class="mb-3 pmm-start-here">
            <ol class="pmm-steps mb-0">
                @foreach ($steps as [$label, $done, $route, $required])
                    <li @class(['is-done' => $done])>
                        <i class="{{ $done ? 'icon-circle-check' : 'icon-circle' }}" aria-hidden="true"></i>
                        @if ($done)
                            <span>{{ $label }} <span class="visually-hidden">(done)</span></span>
                        @else
                            <a href="{{ route($route) }}">{{ $label }}</a>@unless ($required)<span class="text-muted fs-sm"> · optional</span>@endunless
                        @endif
                    </li>
                @endforeach
            </ol>
            @if (Route::has('help.show'))
                <p class="fs-sm text-muted mb-0 mt-2">New here? Read <a href="{{ route('help.show', 'first-steps') }}">First steps</a> in Help &amp; Guides.</p>
            @endif
        </x-section>
    @endif

    {{-- UX-006: this month first (the same figures as the Transactions page summary). --}}
    @if ($month)
        <div class="row g-3 mb-3" aria-label="This month">
            <div class="col-sm-4">
                <x-stat-card :label="'Income · '.$month['label']" icon="icon-trending-up" tone="income"><x-money :amount="$month['income']" />
                    <x-slot:foot><a href="{{ route('workspace.transactions.index', ['type' => 'income', 'from' => $month['from'], 'to' => $month['to']]) }}">See this month's income</a></x-slot:foot></x-stat-card>
            </div>
            <div class="col-sm-4">
                <x-stat-card :label="'Expenses · '.$month['label']" icon="icon-trending-down" tone="expense"><x-money :amount="$month['expense']" />
                    <x-slot:foot>Net of refunds · <a href="{{ route('workspace.transactions.index', ['type' => 'expense', 'from' => $month['from'], 'to' => $month['to']]) }}">See expenses</a></x-slot:foot></x-stat-card>
            </div>
            <div class="col-sm-4">
                <x-stat-card :label="'Saved · '.$month['label']" icon="icon-piggy-bank" :tone="Money::isNegative($month['net']) ? 'expense' : 'info'"><x-money :amount="$month['net']" />
                    <x-slot:foot>Income − expenses{{ $month['pending'] > 0 ? ' · '.$month['pending'].' pending not counted' : '' }}</x-slot:foot></x-stat-card>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-xl-7">
            <x-section title="Waiting and coming up" subtitle="Next 30 days. Amounts are expected until you record them.">
                <x-slot:actions>
                    @can('calendar.view')<x-button :href="route('workspace.calendar')" variant="plain" size="sm" icon="icon-calendar-days">Calendar</x-button>@endcan
                </x-slot:actions>
                <div class="d-flex flex-wrap gap-2 mb-2">
                    @can('recurring.view')<a href="{{ route('workspace.recurring.index') }}"><x-badge tone="primary">{{ $w['recurring'] }} recurring {{ (int) $w['recurring'] === 1 ? 'entry' : 'entries' }} to confirm</x-badge></a>@endcan
                    @can('subscriptions.view')<a href="{{ route('workspace.subscriptions.index') }}"><x-badge tone="warning">{{ $w['subscriptions'] }} {{ (int) $w['subscriptions'] === 1 ? 'subscription' : 'subscriptions' }} to pay</x-badge></a>@endcan
                    @can('emi.view')<a href="{{ route('workspace.emi.index') }}"><x-badge tone="info">{{ $w['emi'] }} EMI {{ (int) $w['emi'] === 1 ? 'installment' : 'installments' }} due</x-badge></a>@endcan
                    @can('calendar.view')<a href="{{ route('workspace.calendar') }}">@endcan<x-badge :tone="$w['overdue'] > 0 ? 'danger' : 'neutral'">{{ $w['overdue'] }} overdue</x-badge>@can('calendar.view')</a>@endcan
                    @if ($p['pending'] > 0 && auth()->user()->can('transactions.view'))
                        <a href="{{ route('workspace.transactions.index', ['status' => 'pending']) }}"><x-badge tone="neutral">{{ $p['pending'] }} pending {{ (int) $p['pending'] === 1 ? 'entry' : 'entries' }}</x-badge></a>
                    @endif
                </div>
                @forelse ($o['items'] as $item)
                    <a href="{{ $item['url'] }}" class="pmm-upcoming-item">
                        <span class="pmm-notif-icon tone-{{ $item['overdue'] ? 'expense' : ($item['action'] ? 'warning' : 'info') }}" aria-hidden="true"><i class="{{ $item['icon'] }}"></i></span>
                        <span class="min-w-0 flex-grow-1">
                            <span class="pmm-cell-title d-block">{{ $item['name'] }}</span>
                            <span class="pmm-cell-sub">{{ $item['what'] }} · {{ Display::calendarDate($item['date']) }}@if ($item['overdue']) · <span class="text-danger">overdue</span>@endif</span>
                        </span>
                        <span class="text-nowrap fw-semibold">{{ Money::format($item['amount']) }}</span>
                    </a>
                @empty
                    <x-state kind="empty" icon="icon-calendar-check" title="Nothing waiting">No renewals, installments, loans or recurring entries in the next 30 days.</x-state>
                @endforelse
            </x-section>
        </div>
        <div class="col-xl-5">
            @if ($p['budgets'] !== null)
                <x-section title="Budgets this period" subtitle="Each budget on its own; budgets are never added together.">
                    <x-slot:actions><x-button :href="route('workspace.budgets.index')" variant="plain" size="sm">All budgets</x-button></x-slot:actions>
                    @forelse ($p['budgets'] as $b)
                        <div class="py-2">
                            <div class="d-flex justify-content-between gap-2">
                                <a class="pmm-cell-title text-truncate" href="{{ route('workspace.budgets.show', $b['reference']) }}">{{ $b['name'] }}</a>
                                <span class="fs-sm text-nowrap @if ($b['over']) text-expense @endif">{{ Money::isNegative($b['remaining']) ? Money::format(Money::negate($b['remaining'])).' over' : Money::format($b['remaining']).' left' }}</span>
                            </div>
                            <x-progress :value="(int) $b['progress']" :text="$b['progress'].'%'" kind="budget" :label="$b['name'].' used'" />
                            <div class="pmm-cell-sub">{{ $b['period'] }} · {{ Money::format($b['spent']) }} of {{ Money::format($b['limit']) }}</div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No active budget is running this period.</p>
                    @endforelse
                </x-section>
            @endif
            @if ($p['goals'] !== null)
                <x-section title="Goals" class="{{ $p['budgets'] !== null ? 'mt-3' : '' }}">
                    <x-slot:actions><x-button :href="route('workspace.goals.index')" variant="plain" size="sm">All goals</x-button></x-slot:actions>
                    @forelse ($p['goals'] as $g)
                        <div class="py-2">
                            <div class="d-flex justify-content-between gap-2">
                                <a class="pmm-cell-title text-truncate" href="{{ route('workspace.goals.show', $g['reference']) }}">{{ $g['name'] }}</a>
                                <span class="fs-sm text-nowrap">{{ Money::format($g['saved']) }} of {{ Money::format($g['target']) }}</span>
                            </div>
                            <x-progress :value="$g['bar']" :text="$g['progress'].'%'" :label="$g['name'].' progress'" />
                            @if ($g['target_date'])<div class="pmm-cell-sub">Target {{ Display::calendarDate($g['target_date']) }}</div>@endif
                        </div>
                    @empty
                        <p class="text-muted mb-0">No active goals.</p>
                    @endforelse
                </x-section>
            @endif
        </div>
    </div>

    {{-- Lifetime and net worth (MRD Part 13) --}}
    <div class="row g-3 mb-3">
        @can('net_worth.view')
            <div class="col-sm-6 col-xl-3">
                <x-stat-card label="Net worth (tracked accounts)" icon="icon-scale" :tone="Money::isNegative($worth['net_worth']) ? 'expense' : 'primary'">
                    <x-money :amount="$worth['net_worth']" />
                    <x-slot:foot><a href="{{ route('workspace.net-worth') }}">Assets {{ Money::format($worth['assets']) }} · Liabilities {{ Money::format($worth['liabilities']) }}</a></x-slot:foot>
                </x-stat-card>
            </div>
        @endcan
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Lifetime income" icon="icon-trending-up" tone="income"><x-money :amount="$l['income']" /><x-slot:foot>{{ $l['first_date'] ? 'Since '.Display::calendarDate($l['first_date']) : 'No completed transactions yet' }}</x-slot:foot></x-stat-card>
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Lifetime expenses" icon="icon-trending-down" tone="expense"><x-money :amount="$l['expense']" /><x-slot:foot>Net of refunds; loan principal never counts</x-slot:foot></x-stat-card>
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Lifetime savings" icon="icon-piggy-bank" :tone="Money::isNegative($l['savings']) ? 'expense' : 'info'"><x-money :amount="$l['savings']" /><x-slot:foot>Income − expenses</x-slot:foot></x-stat-card>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <x-section title="Income and expenses over time" subtitle="{{ $trend['truncated'] ? 'Last '.LifetimeFigures::MAX_MONTHS.' months. Choose a yearly view for your whole history.' : 'Your whole history, from your first transaction.' }}">
                <x-slot:actions>
                    <div class="pmm-segmented" role="group" aria-label="Group the chart">
                        @foreach (LifetimeFigures::GROUPINGS as $key => $groupLabel)
                            <a href="{{ route('workspace.dashboard', ['trend' => $key]) }}" @class(['btn', 'active' => $trend['grouping'] === $key]) aria-pressed="{{ $trend['grouping'] === $key ? 'true' : 'false' }}">{{ $groupLabel }}</a>
                        @endforeach
                    </div>
                </x-slot:actions>
                @if ($trend['buckets'] === [])
                    <x-state kind="empty" icon="icon-chart-column" title="Nothing to chart yet">Completed income and expenses appear here.</x-state>
                @else
                    <x-chart id="lifetime-trend" :config="LifetimeFigures::chart($trend)" label="Income, net expense and savings {{ strtolower(LifetimeFigures::GROUPINGS[$trend['grouping']]) }}" :height="300" />
                    <details class="mt-2">
                        <summary class="fs-sm text-muted">Show the figures</summary>
                        <div class="table-responsive mt-2">
                            <table class="table table-sm mb-0">
                                <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">Income</th><th scope="col" class="text-end">Net expense</th><th scope="col" class="text-end">Savings</th></tr></thead>
                                <tbody>
                                    @foreach (array_reverse($trend['buckets']) as $b)
                                        <tr><td>{{ $b['label'] }}</td><td class="text-end">{{ Money::format($b['income']) }}</td><td class="text-end">{{ Money::format($b['expense']) }}</td><td class="text-end"><x-money :amount="$b['savings']" /></td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endif
            </x-section>
        </div>
        <div class="col-xl-4">
            <x-section title="Expenses by payment method" subtitle="Lifetime, net of refunds.">
                @if ($l['payment_methods'] === [])
                    <x-state kind="empty" icon="icon-chart-pie" title="No expenses yet">Your completed expenses, grouped by how you paid.</x-state>
                @else
                    @php
                        $methods = array_slice($l['payment_methods'], 0, 7);
                        $methodChart = ['type' => 'doughnut', 'data' => ['labels' => array_column($methods, 'name'), 'datasets' => [['label' => 'Net expense', 'data' => array_map(fn ($m) => (float) $m['amount'], $methods)]]], 'options' => ['cutout' => '62%']];
                    @endphp
                    @if (count(array_filter($methods, fn ($m) => ! Money::isNegative($m['amount']))) === count($methods))
                        <x-chart id="payment-methods" :config="$methodChart" label="Lifetime net expense by payment method" :height="200" />
                    @endif
                    <ul class="list-unstyled mb-0 mt-2 pmm-figure-list">
                        @foreach ($l['payment_methods'] as $m)
                            <li><span class="text-truncate">{{ $m['name'] }}</span><span class="fw-semibold">{{ Money::format($m['amount']) }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </x-section>
        </div>
    </div>

    {{-- SIM-002: the detailed position and lifetime totals, below the everyday figures. --}}
    <div class="row g-3 mb-3">
        <div class="col-xl-7">
            <x-section title="Current financial position" subtitle="Balances as of now, from your completed transactions.">
                @can('net_worth.view')
                    <x-slot:actions><x-button :href="route('workspace.net-worth')" variant="plain" size="sm">Net worth details</x-button></x-slot:actions>
                @endcan
                <dl class="pmm-position-grid mb-0">
                    <div><dt>Cash</dt><dd><x-money :amount="$p['cash']" /></dd></div>
                    <div><dt>Bank balances</dt><dd><x-money :amount="$p['bank']" /></dd></div>
                    <div><dt>Card outstanding<x-term name="outstanding" /></dt><dd>{{ Money::format($p['card_outstanding']) }}</dd></div>
                    <div><dt>Receivables<x-term name="receivable" /></dt><dd>{{ Money::format($p['receivables']) }}</dd><span class="pmm-cell-sub">Money lent, principal left</span></div>
                    <div><dt>Payables<x-term name="payable" /></dt><dd>{{ Money::format($p['payables']) }}</dd><span class="pmm-cell-sub">Money borrowed, principal left</span></div>
                    <div><dt>EMI principal left</dt><dd>{{ Money::format($p['emi_principal']) }}</dd><span class="pmm-cell-sub">Card EMI is in card outstanding</span></div>
                    @if ($p['remaining_emi'] !== null)
                        <div><dt>Remaining EMI</dt><dd>{{ Money::format($p['remaining_emi']) }}</dd><span class="pmm-cell-sub">Installments left, with future interest</span></div>
                    @endif
                    @if ($p['subscriptions'] !== null)
                        <div><dt>Active subscriptions</dt><dd>{{ $p['subscriptions']['count'] }}</dd><span class="pmm-cell-sub">About {{ Money::format($p['subscriptions']['monthly_cost']) }} a month (estimate)</span></div>
                    @endif
                    @if ($p['recurring'] !== null)
                        <div><dt>Active recurring rules</dt><dd>{{ $p['recurring'] }}</dd></div>
                    @endif
                    <div><dt>Pending entries<x-term name="pending" /></dt><dd>{{ $p['pending'] }}</dd><span class="pmm-cell-sub">Not counted until completed</span></div>
                </dl>
            </x-section>
        </div>
        <div class="col-xl-5">
            <x-section title="Lifetime totals">
                <ul class="list-unstyled mb-0 pmm-figure-list">
                    @can('loans.view')
                        <li><span>Total lent</span><span class="fw-semibold">{{ Money::format($l['lending']) }}</span></li>
                        <li><span>Total borrowed</span><span class="fw-semibold">{{ Money::format($l['borrowing']) }}</span></li>
                    @endcan
                    @can('emi.view')<li><span>EMI paid</span><span class="fw-semibold">{{ Money::format($l['emi_paid']) }}</span></li>@endcan
                    <li><span>Interest paid <span class="pmm-cell-sub">EMI and loans</span></span><span class="fw-semibold">{{ Money::format($l['interest_paid']) }}</span></li>
                    @can('subscriptions.view')<li><span>Subscription payments</span><span class="fw-semibold">{{ Money::format($l['subscriptions_paid']) }}</span></li>@endcan
                    @can('goals.view')<li><span>Goal contributions <span class="pmm-cell-sub">Earmarked, never an expense</span></span><span class="fw-semibold">{{ Money::format($l['goal_contributions']) }}</span></li>@endcan
                </ul>
            </x-section>
        </div>
    </div>

    @can('transactions.view')
        <div class="mb-3">
            <x-table label="Latest transactions" class="pmm-txn-list" title="Latest transactions" subtitle="Your 10 most recent entries." :empty="$latest->isEmpty()" :compact="true">
                <x-slot:actions><x-button :href="route('workspace.transactions.index')" variant="plain" size="sm">View all</x-button></x-slot:actions>
                <x-slot:head>
                    <th scope="col">Date</th><th scope="col">Description</th><th scope="col">Category</th><th scope="col">Account or card</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="text-end">Amount</th>
                </x-slot:head>
                @foreach ($latest as $transaction)
                    @include('workspace.transactions._row', ['transaction' => $transaction, 'actions' => false])
                @endforeach
                <x-slot:emptyState>
                    <x-state kind="empty" icon="icon-arrow-left-right" title="No transactions yet">Record your first income or expense to see it here.</x-state>
                </x-slot:emptyState>
            </x-table>
        </div>
    @endcan

    <div class="row g-3">
        @can('notifications.view')
            <div class="col-lg-6">
                <x-section title="Recent notifications">
                    <x-slot:actions><x-button :href="route('notifications.index')" variant="plain" size="sm">All notifications</x-button></x-slot:actions>
                    @if ($notifications->isEmpty())
                        <p class="text-muted mb-0">Budget alerts, goals reached and payment reminders appear here.</p>
                    @else
                        <ul class="list-unstyled mb-0 pmm-notif-list">
                            @foreach ($notifications as $n)
                                @include('notifications._item', ['n' => $n])
                            @endforeach
                        </ul>
                    @endif
                </x-section>
            </div>
        @endcan
        @can('my_activity.view')
            <div class="col-lg-6">
                <x-section title="Recent activity">
                    <x-slot:actions><x-button :href="route('settings.activity')" variant="plain" size="sm">Activity log</x-button></x-slot:actions>
                    @forelse ($activity as $a)
                        <div class="d-flex justify-content-between gap-3 py-2 border-bottom pmm-activity-row">
                            <span class="min-w-0"><span class="d-block text-truncate">{{ $a->description }}</span>@if ($a->record_reference)<span class="ref fs-xs">{{ $a->record_reference }}</span>@endif</span>
                            <span class="fs-sm text-muted text-nowrap">{{ Display::dateTime((string) $a->created_at) }}</span>
                        </div>
                    @empty
                        <p class="text-muted mb-0">What you do in your workspace is listed here.</p>
                    @endforelse
                </x-section>
            </div>
        @endcan
    </div>

    <p class="fs-xs text-muted mt-3 mb-0"><i class="icon-shield" aria-hidden="true"></i> Private by design: no administrator — including the Super Admin — can see the financial records in your workspace.</p>
</x-layouts.app>
