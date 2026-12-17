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
    {{--
        Calm dashboard (owner-picked design direction A; on phones direction C through CSS): net worth and this
        month first with quick actions beside it, then what is coming up, budgets and goals, accounts, and the
        latest entries by day. The MRD Part 13 lifetime figures and position follow below.
    --}}
    <div class="pmm-dash-head">
        <div class="min-w-0">
            <div class="pmm-dash-date">{{ $today }}</div>
            <h1 class="pmm-dash-title">{{ $greeting }}, {{ \Illuminate\Support\Str::before($user->full_name, ' ') }}</h1>
        </div>
    </div>


    {{-- UX-005: first steps, until an account and a first transaction exist (worked out from your records). --}}
    @if ($steps)
        <x-section title="Start here" class="mb-3 pmm-start-here">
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


    <div class="row g-3 mb-3">
        <div class="{{ auth()->user()->can('transactions.create') ? 'col-xl-8' : 'col-12' }}">
            <section class="pmm-card pmm-hero" aria-label="Net worth and this month">
                @can('net_worth.view')
                    <div class="pmm-hero-main">
                        <div class="pmm-hero-label">Net worth<x-term name="net_worth" /></div>
                        <div class="pmm-hero-value"><x-money :amount="$worth['net_worth']" /></div>
                        <a class="pmm-hero-sub" href="{{ route('workspace.net-worth') }}">Assets {{ Money::format($worth['assets']) }} · Owed {{ Money::format($worth['liabilities']) }}</a>
                    </div>
                @endcan
                @if ($month)
                    <div class="pmm-hero-month">
                        <a href="{{ route('workspace.transactions.index', ['type' => 'income', 'from' => $month['from'], 'to' => $month['to']]) }}">
                            <span class="pmm-hero-mlabel">In · {{ $month['label'] }}</span><span class="pmm-hero-mvalue is-in">+{{ Money::format($month['income']) }}</span></a>
                        <a href="{{ route('workspace.transactions.index', ['type' => 'expense', 'from' => $month['from'], 'to' => $month['to']]) }}">
                            <span class="pmm-hero-mlabel">Out</span><span class="pmm-hero-mvalue is-out">−{{ Money::format($month['expense']) }}</span></a>
                        <div><span class="pmm-hero-mlabel">Saved</span><span class="pmm-hero-mvalue">{{ Money::format($month['net']) }}</span>
                            @if ($month['pending'] > 0)<span class="pmm-hero-note">{{ $month['pending'] }} pending not counted</span>@endif</div>
                    </div>
                @endif
            </section>
        </div>
        @can('transactions.create')
            <div class="col-xl-4">
                <section class="pmm-card pmm-quick" aria-label="Quick actions">
                    <h2 class="pmm-quick-title">Quick actions</h2>
                    <div class="pmm-quick-grid">
                        <a class="pmm-quick-btn is-expense" href="{{ route('workspace.transactions.create', ['type' => 'expense']) }}"><span class="pmm-quick-icon" aria-hidden="true"><i class="icon-minus"></i></span>Expense</a>
                        <a class="pmm-quick-btn is-income" href="{{ route('workspace.transactions.create', ['type' => 'income']) }}"><span class="pmm-quick-icon" aria-hidden="true"><i class="icon-plus"></i></span>Income</a>
                        <a class="pmm-quick-btn is-transfer" href="{{ route('workspace.transactions.create', ['type' => 'transfer']) }}"><span class="pmm-quick-icon" aria-hidden="true"><i class="icon-arrow-left-right"></i></span>Transfer</a>
                        <a class="pmm-quick-btn is-bill" href="{{ route('workspace.transactions.create', ['type' => 'transfer'] + ($payCard ? ['to' => 'card:'.$payCard->id] : [])) }}"><span class="pmm-quick-icon" aria-hidden="true"><i class="icon-credit-card"></i></span>Pay card bill</a>
                    </div>
                </section>
            </div>
        @endcan
    </div>

    <div class="row g-3 mb-3 pmm-dash-trio">
        <div class="col-lg-6 col-xxl-4">
            <x-section title="Coming up" class="h-100">
                <x-slot:actions>
                    @can('calendar.view')<x-button :href="route('workspace.calendar')" variant="plain" size="sm">Calendar</x-button>@endcan
                </x-slot:actions>
                @if ($w['overdue'] > 0 || $p['pending'] > 0)
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        @if ($w['overdue'] > 0)
                            @can('calendar.view')<a href="{{ route('workspace.calendar') }}">@endcan<x-badge tone="danger">{{ $w['overdue'] }} overdue</x-badge>@can('calendar.view')</a>@endcan
                        @endif
                        @if ($p['pending'] > 0 && auth()->user()->can('transactions.view'))
                            <a href="{{ route('workspace.transactions.index', ['status' => 'pending']) }}"><x-badge tone="neutral">{{ $p['pending'] }} pending {{ (int) $p['pending'] === 1 ? 'entry' : 'entries' }}</x-badge></a>
                        @endif
                    </div>
                @endif
                @forelse (array_slice($o['items'], 0, 5) as $item)
                    <a href="{{ $item['url'] }}" class="pmm-dash-line">
                        <span class="min-w-0">
                            <span class="pmm-cell-title d-block text-truncate">{{ $item['name'] }}</span>
                            <span class="pmm-cell-sub">{{ Display::calendarDate($item['date']) }} · {{ $item['what'] }}@if ($item['overdue']) · <span class="text-danger">overdue</span>@endif</span>
                        </span>
                        <span class="pmm-dash-amount">{{ Money::format($item['amount']) }}</span>
                    </a>
                @empty
                    <x-state kind="empty" icon="icon-calendar-check" title="Nothing coming up">No renewals, installments, loans or recurring entries in the next 30 days.</x-state>
                @endforelse
                @if (count($o['items']) > 5 && auth()->user()->can('calendar.view'))
                    <a class="fs-sm d-inline-block mt-2" href="{{ route('workspace.calendar') }}">{{ count($o['items']) - 5 }} more in the calendar</a>
                @endif
            </x-section>
        </div>
        @if ($p['budgets'] !== null || $p['goals'] !== null)
            <div class="col-lg-6 col-xxl-4">
                <x-section :title="$p['budgets'] !== null ? 'Budget and goals' : 'Goals'" class="h-100">
                    <x-slot:actions>
                        @if ($p['budgets'] !== null)<x-button :href="route('workspace.budgets.index')" variant="plain" size="sm">Budgets</x-button>@endif
                        @if ($p['goals'] !== null)<x-button :href="route('workspace.goals.index')" variant="plain" size="sm">Goals</x-button>@endif
                    </x-slot:actions>
                    @if ($p['budgets'] !== null)
                        @forelse ($p['budgets'] as $b)
                            <div class="pmm-dash-meter">
                                <div class="d-flex justify-content-between gap-2">
                                    <a class="pmm-cell-title text-truncate" href="{{ route('workspace.budgets.show', $b['reference']) }}">{{ $b['name'] }}</a>
                                    <span class="fs-sm text-nowrap text-muted">{{ Money::format($b['spent']) }} of {{ Money::format($b['limit']) }}</span>
                                </div>
                                <x-progress :value="(int) $b['progress']" :text="$b['progress'].'%'" kind="budget" :label="$b['name'].' used'" />
                                <div @class(['pmm-cell-sub', 'text-expense' => $b['over']])>{{ Money::isNegative($b['remaining']) ? Money::format(Money::negate($b['remaining'])).' over' : Money::format($b['remaining']).' left' }} · {{ $b['period'] }}</div>
                            </div>
                        @empty
                            <p class="text-muted mb-2">No budget is running this period.</p>
                        @endforelse
                    @endif
                    @if ($p['goals'] !== null)
                        @if ($p['budgets'] !== null)<div class="pmm-dash-subhead">Goals</div>@endif
                        @forelse ($p['goals'] as $g)
                            <div class="pmm-dash-meter">
                                <div class="d-flex justify-content-between gap-2">
                                    <a class="pmm-cell-title text-truncate" href="{{ route('workspace.goals.show', $g['reference']) }}">{{ $g['name'] }}</a>
                                    <span class="fs-sm text-nowrap text-muted">{{ Money::format($g['saved']) }} of {{ Money::format($g['target']) }}</span>
                                </div>
                                <x-progress :value="$g['bar']" :text="$g['progress'].'%'" :label="$g['name'].' progress'" />
                            </div>
                        @empty
                            <p class="text-muted mb-0">No active goals.</p>
                        @endforelse
                    @endif
                </x-section>
            </div>
        @endif
        @if (auth()->user()->can('accounts.view') || auth()->user()->can('cards.view'))
            <div class="col-lg-6 col-xxl-4 pmm-dash-acc-col">
                <x-section title="Accounts" class="h-100">
                    <x-slot:actions>
                        @can('accounts.view')<x-button :href="route('workspace.accounts.index')" variant="plain" size="sm">Manage</x-button>@endcan
                    </x-slot:actions>
                    <div class="pmm-dash-accounts">
                        @foreach ($accounts as $a)
                            <a class="pmm-dash-account" href="{{ route('workspace.accounts.show', $a->reference) }}">
                                <span class="min-w-0"><span class="pmm-cell-title d-block text-truncate">{{ $a->name }}</span>
                                    <span class="pmm-cell-sub">{{ $a->account_type === 'cash' ? 'Cash' : 'Bank' }}{{ $a->account_number_last4 ? ' ••'.$a->account_number_last4 : '' }}</span></span>
                                <span class="pmm-dash-amount"><x-money :amount="(string) $a->current_balance" /></span>
                            </a>
                        @endforeach
                        @foreach ($cards as $c)
                            @php $owed = (string) $c->current_outstanding; @endphp
                            <a @class(['pmm-dash-account', 'is-card' => $c->card_type === 'credit']) href="{{ route('workspace.cards.show', $c->reference) }}">
                                <span class="min-w-0"><span class="pmm-cell-title d-block text-truncate">{{ $c->name }}</span>
                                    <span class="pmm-cell-sub">@if ($c->card_type === 'credit')Credit card · owed{{ $c->credit_limit !== null ? ' · '.Money::percentOf($owed, (string) $c->credit_limit).'% used' : '' }}@else Prepaid card @endif</span></span>
                                <span class="pmm-dash-amount">{{ $c->card_type === 'credit' ? Money::format($owed) : Money::format(Money::negate($owed)) }}</span>
                            </a>
                        @endforeach
                        @if ($accounts->isEmpty() && $cards->isEmpty())
                            <p class="text-muted mb-0">No accounts yet.</p>
                        @endif
                    </div>
                </x-section>
            </div>
        @endif
    </div>

    @can('transactions.view')
        <x-section title="Recent" class="mb-3 pmm-dash-recent">
            <x-slot:actions><x-button :href="route('workspace.transactions.index')" variant="plain" size="sm">All transactions</x-button></x-slot:actions>
            @forelse ($recentDays as $day => $entries)
                <div class="pmm-dash-day">{{ $day === $todayDate ? 'Today' : ($day === $yesterdayDate ? 'Yesterday' : Display::calendarDate($day)) }}</div>
                @foreach ($entries as $t)
                    @php
                        $place = $t->type->value === 'transfer'
                            ? trim(($t->sourceAccount?->name ?? '').' → '.($t->destinationAccount?->name ?? $t->destinationCard?->name ?? ''))
                            : ($t->sourceAccount?->name ?? $t->sourceCard?->name ?? '');
                        $what = $t->is_split ? 'Split' : ($t->category?->name ?? $t->type->label());
                    @endphp
                    <a class="pmm-dash-txn" href="{{ route('workspace.transactions.show', $t->reference) }}">
                        <span class="pmm-dash-avatar tone-{{ $t->type->tone() }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($what, 0, 1)) }}</span>
                        <span class="min-w-0 flex-grow-1">
                            <span class="pmm-cell-title">{{ $t->description ?: $t->type->label() }}</span>
                            @if ($t->status->value !== 'completed') <x-status-badge :status="$t->status" />@endif
                            <span class="pmm-cell-sub d-block text-truncate">{{ $what }}{{ $place !== '' ? ' · '.$place : '' }}</span>
                        </span>
                        <span class="pmm-dash-amount"><x-money :amount="(string) $t->amount" :type="$t->type" /></span>
                    </a>
                @endforeach
            @empty
                <x-state kind="empty" icon="icon-arrow-left-right" title="No transactions yet">Record your first income or expense to see it here.</x-state>
            @endforelse
        </x-section>
    @endcan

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
            <x-stat-card label="Lifetime expenses" icon="icon-trending-down" tone="expense"><x-money :amount="$l['expense']" /><x-slot:foot>Loan principal never counts</x-slot:foot></x-stat-card>
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Lifetime savings" icon="icon-piggy-bank" :tone="Money::isNegative($l['savings']) ? 'expense' : 'info'"><x-money :amount="$l['savings']" /></x-stat-card>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <x-section title="Income and expenses over time">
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
                    <div><dt>Receivables<x-term name="receivable" /></dt><dd>{{ Money::format($p['receivables']) }}</dd></div>
                    <div><dt>Payables<x-term name="payable" /></dt><dd>{{ Money::format($p['payables']) }}</dd></div>
                    <div><dt>EMI principal left</dt><dd>{{ Money::format($p['emi_principal']) }}</dd><span class="pmm-cell-sub">Card EMI is in card outstanding</span></div>
                    @if ($p['remaining_emi'] !== null)
                        <div><dt>Remaining EMI</dt><dd>{{ Money::format($p['remaining_emi']) }}</dd></div>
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
                    <li><span>Interest paid </span><span class="fw-semibold">{{ Money::format($l['interest_paid']) }}</span></li>
                    @can('subscriptions.view')<li><span>Subscription payments</span><span class="fw-semibold">{{ Money::format($l['subscriptions_paid']) }}</span></li>@endcan
                    @can('goals.view')<li><span>Goal contributions <span class="pmm-cell-sub">Earmarked, never an expense</span></span><span class="fw-semibold">{{ Money::format($l['goal_contributions']) }}</span></li>@endcan
                </ul>
            </x-section>
        </div>
    </div>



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
