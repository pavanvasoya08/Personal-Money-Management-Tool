{{--
    Financial calendar: one month of transactions and dates to watch (FinancialCalendar service). Expected dates
    are projections from schedules and never count as money in or out. Read only.
--}}
@use('App\Support\Money')
@use('App\View\Display')
@php
    $days = $cal['days'];
    $selected = $days[$day];
    $stateLabel = ['overdue' => 'Overdue', 'due' => 'Due', 'expected' => 'Expected', 'done' => 'Done', 'skipped' => 'Skipped'];
    $stateTone = ['overdue' => 'danger', 'due' => 'warning', 'expected' => 'info', 'done' => 'success', 'skipped' => 'neutral'];
    $link = fn (string $date) => route('workspace.calendar', ['month' => $cal['month'], 'day' => $date]);
@endphp
<x-layouts.app title="Financial calendar">
    <x-page-header title="Financial calendar" subtitle="Your transactions and the dates to watch: installments, renewals, recurring entries, loans, goals and card due days.">
        <x-slot:actions>
            <div class="d-flex align-items-center gap-2">
                <x-icon-button :href="route('workspace.calendar', ['month' => $cal['previous']])" icon="icon-chevron-left" label="Previous month" />
                <span class="fw-semibold text-nowrap pmm-cal-month" aria-live="polite">{{ $cal['label'] }}</span>
                <x-icon-button :href="route('workspace.calendar', ['month' => $cal['next']])" icon="icon-chevron-right" label="Next month" />
                @if ($cal['month'] !== $cal['current'])
                    <x-button :href="route('workspace.calendar')" variant="default" size="sm">This month</x-button>
                @endif
            </div>
        </x-slot:actions>
    </x-page-header>

    @if ($cal['totals'])
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3"><x-stat-card label="Income in {{ $cal['label'] }}" icon="icon-trending-up" tone="income">{{ Money::format($cal['totals']['income']) }}</x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Expenses" icon="icon-trending-down" tone="expense">{{ Money::format($cal['totals']['expense']) }}<x-slot:foot>Net of refunds</x-slot:foot></x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Savings" icon="icon-piggy-bank" tone="info"><x-money :amount="$cal['totals']['net']" /></x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Pending entries" icon="icon-hourglass" tone="warning">{{ $cal['totals']['pending'] }}<x-slot:foot>Not counted until completed</x-slot:foot></x-stat-card></div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <x-section body-class="pmm-card-body p-0 p-md-3">
                {{-- Month grid (tablet and up) --}}
                <div class="pmm-cal d-none d-md-block" role="grid" aria-label="{{ $cal['label'] }}">
                    <div class="pmm-cal-row pmm-cal-weekdays" role="row">
                        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                            <div role="columnheader">{{ $weekday }}</div>
                        @endforeach
                    </div>
                    @foreach ($cal['weeks'] as $week)
                        <div class="pmm-cal-row" role="row">
                            @foreach ($week as $date)
                                @if ($date === null)
                                    <div class="pmm-cal-day is-outside" role="gridcell" aria-hidden="true"></div>
                                @else
                                    @php
                                        $d = $days[$date];
                                        $chips = array_slice($d['events'], 0, 3);
                                        $more = count($d['events']) - count($chips) + count($d['transactions']);
                                    @endphp
                                    <a href="{{ $link($date) }}" role="gridcell" @class(['pmm-cal-day', 'is-today' => $date === $cal['today'], 'is-selected' => $date === $day])
                                        aria-label="{{ Display::calendarDate($date) }}: {{ count($d['transactions']) }} transactions, {{ count($d['events']) }} dates to watch" @if ($date === $day) aria-current="date" @endif>
                                        <span class="pmm-cal-num">{{ (int) substr($date, 8, 2) }}</span>
                                        @if ($d['totals'])
                                            <span class="pmm-cal-totals">
                                                @if (Money::compare($d['totals']['income'], '0') !== 0)<span class="text-income">+{{ Money::group($d['totals']['income']) }}</span>@endif
                                                @if (Money::compare($d['totals']['expense'], '0') !== 0)<span class="text-expense">&minus;{{ Money::group($d['totals']['expense']) }}</span>@endif
                                            </span>
                                        @endif
                                        @foreach ($chips as $e)
                                            <span class="pmm-cal-chip is-{{ $e['state'] }}"><i class="{{ $e['icon'] }}" aria-hidden="true"></i><span class="text-truncate">{{ $e['title'] }}</span></span>
                                        @endforeach
                                        @if ($more > 0)<span class="pmm-cal-more">{{ count($d['transactions']) > 0 && count($d['events']) <= 3 ? $more.' '.\Illuminate\Support\Str::plural('entry', $more) : '+'.$more.' more' }}</span>@endif
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    @endforeach
                </div>

                {{-- Agenda (phones): only days with something on them --}}
                <div class="d-md-none">
                    @php $busy = array_filter($days, fn ($d) => $d['events'] !== [] || $d['transactions'] !== []); @endphp
                    @forelse ($busy as $date => $d)
                        <a href="{{ $link($date) }}" @class(['pmm-cal-agenda', 'is-today' => $date === $cal['today'], 'is-selected' => $date === $day])>
                            <span class="pmm-cal-agenda-date"><span class="fw-semibold">{{ (int) substr($date, 8, 2) }}</span><span class="fs-xs text-muted">{{ (new DateTimeImmutable($date))->format('D') }}</span></span>
                            <span class="min-w-0 flex-grow-1">
                                @foreach (array_slice($d['events'], 0, 2) as $e)
                                    <span class="d-block text-truncate"><i class="{{ $e['icon'] }}" aria-hidden="true"></i> {{ $e['title'] }} <span class="pmm-cell-sub">· {{ $stateLabel[$e['state']] }}</span></span>
                                @endforeach
                                @if (count($d['events']) > 2)<span class="pmm-cell-sub d-block">+{{ count($d['events']) - 2 }} more dates</span>@endif
                                @if ($d['transactions'])<span class="pmm-cell-sub d-block">{{ count($d['transactions']) }} {{ \Illuminate\Support\Str::plural('transaction', count($d['transactions'])) }}</span>@endif
                            </span>
                            @if ($d['totals'])<span class="text-end fs-sm text-nowrap"><x-money :amount="$d['totals']['net']" /></span>@endif
                        </a>
                    @empty
                        <x-state kind="empty" icon="icon-calendar" title="A quiet month">No transactions or dates to watch in {{ $cal['label'] }}.</x-state>
                    @endforelse
                </div>
            </x-section>
            <div class="d-flex flex-wrap gap-3 mt-2 fs-xs text-muted pmm-cal-legend" aria-label="Legend">
                @foreach ($stateLabel as $key => $text)<span><span class="pmm-cal-dot is-{{ $key }}" aria-hidden="true"></span> {{ $text }}</span>@endforeach
                <span>Expected dates are projected from schedules; nothing counts until you record or confirm it.</span>
            </div>
        </div>

        <div class="col-xl-4">
            <x-section :title="Display::calendarDate($day)" :subtitle="$day === $cal['today'] ? 'Today' : (new DateTimeImmutable($day))->format('l')">
                @if ($selected['totals'])
                    <div class="d-flex flex-wrap gap-3 mb-3 fs-sm">
                        <span>In <strong>{{ Money::format($selected['totals']['income']) }}</strong></span>
                        <span>Out <strong>{{ Money::format($selected['totals']['expense']) }}</strong></span>
                    </div>
                @endif

                <h3 class="h6">Dates to watch</h3>
                @forelse ($selected['events'] as $e)
                    <a href="{{ $e['url'] }}" class="pmm-upcoming-item">
                        <span class="pmm-notif-icon tone-{{ ['overdue' => 'expense', 'due' => 'warning', 'done' => 'income'][$e['state']] ?? 'info' }}" aria-hidden="true"><i class="{{ $e['icon'] }}"></i></span>
                        <span class="min-w-0 flex-grow-1">
                            <span class="pmm-cell-title d-block text-truncate">{{ $e['title'] }}</span>
                            <span class="pmm-cell-sub">{{ $e['what'] }}</span>
                        </span>
                        <span class="text-end text-nowrap">
                            @if ($e['amount'] !== null)<span class="d-block fw-semibold">{{ Money::format($e['amount']) }}</span>@endif
                            <x-badge :tone="$stateTone[$e['state']]">{{ $stateLabel[$e['state']] }}</x-badge>
                        </span>
                    </a>
                @empty
                    <p class="text-muted fs-sm">Nothing due on this day.</p>
                @endforelse

                @can('transactions.view')
                    <h3 class="h6 mt-3">Transactions</h3>
                    @forelse ($selected['transactions'] as $t)
                        <a href="{{ route('workspace.transactions.show', $t['reference']) }}" class="pmm-upcoming-item">
                            <span class="min-w-0 flex-grow-1">
                                <span class="pmm-cell-title d-block text-truncate">{{ $t['title'] }}</span>
                                <span class="pmm-cell-sub"><span class="ref">{{ $t['reference'] }}</span> · {{ $t['time'] }}{{ $t['status'] === 'pending' ? ' · pending' : '' }}</span>
                            </span>
                            <x-money :amount="$t['amount']" :type="$t['type']" />
                        </a>
                    @empty
                        <p class="text-muted fs-sm mb-0">No transactions on this day.</p>
                    @endforelse
                    @can('transactions.create')
                        <div class="mt-3"><x-button :href="route('workspace.transactions.create')" variant="default" size="sm" icon="icon-plus">Add transaction</x-button></div>
                    @endcan
                @endcan
            </x-section>
        </div>
    </div>
</x-layouts.app>
