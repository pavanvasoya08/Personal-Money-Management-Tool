{{--
    Personal financial dashboard. Every figure is calculated on the server by the shared reporting services
    (CurrentPosition, NetWorth, ObligationOverview, PeriodTotals); this view only presents them.
    Expected amounts (renewals, recurring entries, the subscription estimate) are labelled as expected and never
    mixed with actual figures.
--}}
@use('App\Support\Money')
@use('App\View\Display')
@php
    $o = $overview; $w = $o['waiting']; $p = $position; $worth = $p['net_worth'];
@endphp
<x-layouts.app title="Dashboard">
    {{--
        Calm dashboard (owner-picked design direction A; on phones direction C through CSS): net worth and this
        month first with quick actions beside it, then what is coming up, budgets and goals, accounts, and the
        latest entries by day, as on the owner-approved design canvas.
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


    @php
        $canAdd = auth()->user()->can('transactions.create');
        $payBill = route('workspace.transactions.create', ['type' => 'transfer'] + ($payCard ? ['to' => 'card:'.$payCard->id] : []));
    @endphp
    <div class="row g-3 mb-3">
        {{-- Net worth and this month (owner-approved design, 17 Dec 2026), quick actions in their own card beside it. --}}
        <div @class(['col-lg-8 col-xxl-9' => $canAdd, 'col-12' => ! $canAdd])>
            <section class="pmm-card pmm-nw" aria-label="Net worth and this month">
                @can('net_worth.view')
                    <div class="pmm-nw-label">Net worth<x-term name="net_worth" /></div>
                    <div class="pmm-nw-value"><x-money :amount="$worth['net_worth']" /></div>
                    <a class="pmm-nw-sub" href="{{ route('workspace.net-worth') }}">Assets {{ Money::format($worth['assets']) }} · Owed {{ Money::format($worth['liabilities']) }}</a>
                @endcan
                @if ($month)
                    <div class="pmm-nw-month">
                        <div class="pmm-nw-month-head">
                            <h2 class="pmm-nw-month-title">This month</h2>
                            <span class="pmm-nw-period">{{ $month['label'] }}</span>
                        </div>
                        <div class="pmm-nw-tiles">
                            <a class="pmm-nw-tile" href="{{ route('workspace.transactions.index', ['type' => 'income', 'from' => $month['from'], 'to' => $month['to']]) }}">
                                <span class="pmm-nw-mark tone-income" aria-hidden="true"><i class="icon-arrow-down"></i></span>
                                <span class="min-w-0"><span class="pmm-nw-tlabel"><span class="d-none d-sm-inline">Money in</span><span class="d-sm-none">In · {{ mb_substr($month['label'], 0, 3) }}</span></span>
                                    <span class="pmm-nw-tvalue text-income">+{{ Money::format($month['income']) }}</span></span>
                            </a>
                            <a class="pmm-nw-tile" href="{{ route('workspace.transactions.index', ['type' => 'expense', 'from' => $month['from'], 'to' => $month['to']]) }}">
                                <span class="pmm-nw-mark tone-expense" aria-hidden="true"><i class="icon-arrow-up"></i></span>
                                <span class="min-w-0"><span class="pmm-nw-tlabel"><span class="d-none d-sm-inline">Money out</span><span class="d-sm-none">Out</span></span>
                                    <span class="pmm-nw-tvalue text-expense">−{{ Money::format($month['expense']) }}</span></span>
                            </a>
                            <div class="pmm-nw-tile">
                                <span class="pmm-nw-mark tone-primary" aria-hidden="true">₹</span>
                                <span class="min-w-0"><span class="pmm-nw-tlabel">Saved</span>
                                    <span class="pmm-nw-tvalue">{{ Money::format($month['net']) }}</span></span>
                            </div>
                        </div>
                        @if ($month['pending'] > 0)<p class="pmm-nw-note">{{ $month['pending'] }} pending {{ (int) $month['pending'] === 1 ? 'entry is' : 'entries are' }} not counted yet.</p>@endif
                    </div>
                @endif
            </section>
        </div>
        @if ($canAdd)
            <div class="col-lg-4 col-xxl-3">
                <section class="pmm-card pmm-qa" aria-labelledby="pmm-qa-title">
                    <h2 class="pmm-qa-title" id="pmm-qa-title">Quick actions</h2>
                    <div class="pmm-qa-grid">
                        <a class="pmm-qa-btn is-expense" href="{{ route('workspace.transactions.create', ['type' => 'expense']) }}"><span class="pmm-qa-icon" aria-hidden="true"><i class="icon-minus"></i></span>Expense</a>
                        <a class="pmm-qa-btn is-income" href="{{ route('workspace.transactions.create', ['type' => 'income']) }}"><span class="pmm-qa-icon" aria-hidden="true"><i class="icon-plus"></i></span>Income</a>
                        <a class="pmm-qa-btn is-transfer" href="{{ route('workspace.transactions.create', ['type' => 'transfer']) }}"><span class="pmm-qa-icon" aria-hidden="true"><i class="icon-arrow-left-right"></i></span>Transfer</a>
                        <a class="pmm-qa-btn is-bill" href="{{ $payBill }}"><span class="pmm-qa-icon" aria-hidden="true"><i class="icon-credit-card"></i></span><span class="d-none d-sm-inline">Pay card bill</span><span class="d-sm-none">Pay card</span></a>
                    </div>
                </section>
            </div>
        @endif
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
                        <span class="pmm-dash-avatar pmm-dash-avatar-sm {{ ['tone-warning', 'tone-primary', 'tone-obligation', 'tone-income', 'tone-info'][$loop->index % 5] }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($item['name'], 0, 1)) }}</span>
                        <span class="min-w-0 flex-grow-1">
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
                                @if (Money::isNegative($b['remaining']))
                                    <div class="pmm-cell-sub text-expense">{{ Money::format(Money::negate($b['remaining'])) }} over · {{ $b['period'] }}</div>
                                @endif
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
                                <span class="pmm-dash-avatar pmm-dash-avatar-sm {{ $a->account_type === 'cash' ? 'tone-income' : 'tone-primary' }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($a->name, 0, 1)) }}</span>
                                <span class="min-w-0 flex-grow-1"><span class="pmm-cell-title d-block text-truncate">{{ $a->name }}</span>
                                    <span class="pmm-cell-sub">{{ $a->account_type === 'cash' ? 'Cash' : 'Bank' }}{{ $a->account_number_last4 ? ' ••'.$a->account_number_last4 : '' }}</span></span>
                                <span class="pmm-dash-amount"><x-money :amount="(string) $a->current_balance" /></span>
                            </a>
                        @endforeach
                        @foreach ($cards as $c)
                            @php $owed = (string) $c->current_outstanding; @endphp
                            <a @class(['pmm-dash-account', 'is-card' => $c->card_type === 'credit']) href="{{ route('workspace.cards.show', $c->reference) }}">
                                <span class="pmm-dash-avatar pmm-dash-avatar-sm tone-warning" aria-hidden="true">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}</span>
                                <span class="min-w-0 flex-grow-1"><span class="pmm-cell-title d-block text-truncate">{{ $c->name }}</span>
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
</x-layouts.app>
