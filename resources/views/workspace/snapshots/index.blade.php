{{--
    Financial Snapshot Dashboard (MRD Part 18). A frozen snapshot shows its stored figures; a month without one
    shows Live Data (U-1), calculated by the same SnapshotFigures service and labelled as not yet frozen.
--}}
@use('App\Support\Money')
@use('App\View\Display')
@php
    $a = $figures['activity']; $pos = $figures['position']; $ob = $figures['obligations']; $plan = $figures['planning'];
    $frozen = $snapshot !== null;
    $userId = (string) auth()->id();
@endphp
<x-layouts.app title="Financial snapshots">
    <x-page-header title="Financial snapshots" subtitle="Each completed month, frozen on the 5th at 02:00 so you have time to correct last month's entries first.">
        <x-slot:actions>
            @include('workspace.reports._export', ['module' => 'snapshots', 'report' => 'financial_snapshot', 'params' => ['month' => $month]])
        </x-slot:actions>
    </x-page-header>
    @include('workspace.reports._hub')

    <x-section class="mb-3">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
            <form method="GET" action="{{ route('workspace.snapshots.index') }}" class="d-flex align-items-end gap-2">
                <div>
                    <label class="form-label d-block fs-xs mb-1" for="snap-month">Month</label>
                    <select id="snap-month" name="month" class="form-select form-select-sm w-auto" data-auto-submit>
                        @foreach ($months as $option)
                            <option value="{{ $option }}" @selected($option === $month)>{{ \Illuminate\Support\Carbon::parse($option.'-01')->format('F Y') }}{{ $history->contains(fn ($s) => sprintf('%04d-%02d', $s->period_year, $s->period_month) === $option) ? '' : ' (live)' }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><x-button type="submit" variant="default" size="sm">Show</x-button></noscript>
            </form>
            <div class="text-end">
                @if ($frozen)
                    <x-badge tone="primary" icon="icon-lock">Frozen snapshot</x-badge>
                    <div class="fs-sm text-muted mt-1"><span class="ref">{{ $snapshot->reference }}</span> · version {{ $snapshot->version }} · made {{ $snapshot->generated_by === 'system' ? 'automatically' : 'by you' }} on {{ Display::dateTime($snapshot->generated_at) }}</div>
                @else
                    <x-badge tone="live" icon="icon-activity">Live data — not yet frozen</x-badge>
                    <div class="fs-sm text-muted mt-1">Calculated from your records as they are now; it changes when you correct entries.</div>
                @endif
            </div>
        </div>
    </x-section>

    @if (! $frozen)
        <x-alert tone="info" icon="icon-info" class="mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 w-100">
                <span>{{ $period->label }} has no snapshot yet. Last month's snapshot is made automatically at 02:00 on the 5th, in your timezone.</span>
                @can('snapshots.create')
                    <form method="POST" action="{{ route('workspace.snapshots.store') }}">
                        @csrf
                        <input type="hidden" name="month" value="{{ $month }}">
                        <x-button type="submit" variant="default" size="sm" icon="icon-camera">Freeze {{ $period->label }} now</x-button>
                    </form>
                @endcan
            </div>
        </x-alert>
    @elseif ($changed)
        <x-alert tone="warning" icon="icon-triangle-alert" class="mb-3">
            <div class="w-100">
                <strong>Source data has changed since this snapshot was created</strong>@if ($changed_at) (last change {{ Display::dateTime($changed_at) }})@endif.
                The snapshot keeps its frozen figures until you recalculate it.
                @can('snapshots.edit')
                    <form method="POST" action="{{ route('workspace.snapshots.recalculate', $snapshot->reference) }}" class="mt-2 d-flex flex-wrap align-items-end gap-2">
                        @csrf
                        <div class="flex-grow-1" style="min-width: 14rem">
                            <label class="form-label d-block fs-xs mb-1" for="snap-reason">Reason (optional)</label>
                            <input id="snap-reason" type="text" name="reason" maxlength="255" class="form-control form-control-sm" value="{{ old('reason') }}">
                        </div>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" name="confirm" value="1" id="snap-confirm" required>
                            <label class="form-check-label fs-sm" for="snap-confirm">Replace the figures; keep the current ones in history</label>
                        </div>
                        <x-button type="submit" variant="primary" size="sm" icon="icon-refresh-cw">Recalculate</x-button>
                    </form>
                    @error('confirm')<div class="text-danger fs-sm mt-1">{{ $message }}</div>@enderror
                @endcan
            </div>
        </x-alert>
    @endif
    @error('month')<x-alert tone="danger" class="mb-3">{{ $message }}</x-alert>@enderror

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card label="Income" icon="icon-trending-up" tone="income">{{ Money::format($a['income']) }}<x-slot:foot>{{ $period->label }}</x-slot:foot></x-stat-card></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Expenses" icon="icon-trending-down" tone="expense">{{ Money::format($a['expense']) }}<x-slot:foot>Gross {{ Money::format($a['gross_expense']) }} − refunds {{ Money::format($a['refunds']) }}</x-slot:foot></x-stat-card></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Savings" icon="icon-piggy-bank" :tone="Money::isNegative($a['savings']) ? 'expense' : 'info'"><x-money :amount="$a['savings']" /><x-slot:foot>{{ $a['savings_rate'] === null ? 'No savings rate without income' : 'Savings rate '.$a['savings_rate'].'%' }}</x-slot:foot></x-stat-card></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Net worth at month end" icon="icon-scale" :tone="Money::isNegative($pos['net_worth']) ? 'expense' : 'primary'"><x-money :amount="$pos['net_worth']" /><x-slot:foot>Tracked accounts · {{ Display::calendarDate($period->end) }}</x-slot:foot></x-stat-card></div>
    </div>

    @if ($compare)
        @php $prev = $compare->previous_figures; @endphp
        <x-section :title="'Version '.$compare->from_version.' compared with version '.$snapshot->version" subtitle="Previous figures are kept for reference; they can't be restored or edited." class="mb-3">
            <x-slot:actions><x-button :href="route('workspace.snapshots.index', ['month' => $month])" variant="plain" size="sm">Close</x-button></x-slot:actions>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Figure</th><th scope="col" class="text-end">Version {{ $compare->from_version }}</th><th scope="col" class="text-end">Version {{ $snapshot->version }}</th><th scope="col" class="text-end">Difference</th></tr></thead>
                    <tbody>
                        @foreach (['total_income' => 'Income', 'total_expense' => 'Net expense', 'net_savings' => 'Savings', 'total_assets' => 'Assets', 'total_liabilities' => 'Liabilities', 'net_worth' => 'Net worth'] as $key => $label)
                            <tr><td>{{ $label }}</td><td class="text-end">{{ Money::format($prev['headline'][$key] ?? '0') }}</td><td class="text-end">{{ Money::format($headline[$key]) }}</td><td class="text-end">{{ Money::format(Money::subtract($headline[$key], $prev['headline'][$key] ?? '0'), true) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-section>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-xl-6"><x-section title="Expenses by category" subtitle="Net of refunds.">@include('workspace.reports._breakdown', ['rows' => $a['expense_by_category'], 'label' => 'Category', 'empty' => 'No expenses this month.'])</x-section></div>
        <div class="col-xl-6">
            <x-section title="Income by category">@include('workspace.reports._breakdown', ['rows' => $a['income_by_category'], 'label' => 'Category', 'empty' => 'No income this month.'])</x-section>
            <x-section title="Expenses by payment method" class="mt-3">@include('workspace.reports._breakdown', ['rows' => $a['payment_methods'], 'label' => 'Payment method', 'empty' => 'No expenses this month.'])</x-section>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-7">
            <x-section title="Position at month end" :subtitle="'Assets '.Money::format($pos['assets']).' · liabilities '.Money::format($pos['liabilities'])">
                @php $shown = array_filter($pos['groups'], fn ($g) => $g['lines'] !== [] || Money::compare($g['total'], '0') !== 0); @endphp
                @forelse ($shown as $group)
                    <div class="pmm-worth-group">
                        <div class="pmm-worth-head"><h3 class="h6 mb-0">{{ $group['label'] }} <span class="fs-xs text-muted">{{ $group['side'] === 'asset' ? 'asset' : 'liability' }}</span></h3><span class="fw-semibold">{{ Money::format($group['total']) }}</span></div>
                        <ul class="list-unstyled mb-0">
                            @foreach ($group['lines'] as $line)
                                <li class="pmm-worth-line"><span class="min-w-0 text-truncate">{{ $line['name'] }} <span class="ref fs-xs">{{ $line['reference'] }}</span></span><x-money :amount="$line['amount']" /></li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-muted mb-0">No accounts, cards, loans or EMI plans at the end of this month.</p>
                @endforelse
            </x-section>
        </div>
        <div class="col-xl-5">
            <x-section title="Obligations in the month">
                <ul class="list-unstyled mb-0 pmm-figure-list">
                    <li><span>EMI paid — principal</span><span class="fw-semibold">{{ Money::format($ob['emi_principal_paid']) }}</span></li>
                    <li><span>EMI paid — interest</span><span class="fw-semibold">{{ Money::format($ob['emi_interest_paid']) }}</span></li>
                    <li><span>Loan repayments made</span><span class="fw-semibold">{{ Money::format($ob['loan_repayments_made']) }}</span></li>
                    <li><span>Loan repayments received</span><span class="fw-semibold">{{ Money::format($ob['loan_repayments_received']) }}</span></li>
                    <li><span>Subscription payments</span><span class="fw-semibold">{{ Money::format($ob['subscription_payments']) }}</span></li>
                    <li><span>Overdue at month end <span class="pmm-cell-sub">{{ $ob['overdue_count'] }} {{ \Illuminate\Support\Str::plural('item', $ob['overdue_count']) }}</span></span><span class="fw-semibold @if ($ob['overdue_count'] > 0) text-expense @endif">{{ Money::format($ob['overdue_amount']) }}</span></li>
                </ul>
                @if ($ob['overdue'] !== [])
                    <ul class="list-unstyled mb-0 mt-2 fs-sm">
                        @foreach ($ob['overdue'] as $o)<li class="d-flex justify-content-between gap-2 py-1"><span class="text-truncate">{{ $o['name'] }}</span><span class="text-nowrap">{{ Money::format($o['amount']) }}</span></li>@endforeach
                    </ul>
                @endif
            </x-section>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <x-section title="Budgets" subtitle="Each budget's period at month end; budgets are never added together.">
                @forelse ($plan['budgets'] as $b)
                    <div class="py-2">
                        <div class="d-flex justify-content-between gap-2"><span class="pmm-cell-title text-truncate">{{ $b['name'] }} <span class="fs-xs text-muted">{{ $b['period'] }}</span></span>
                            <span class="fs-sm text-nowrap @if ($b['over']) text-expense @endif">{{ Money::isNegative($b['remaining']) ? Money::format(Money::negate($b['remaining'])).' over' : Money::format($b['remaining']).' left' }}</span></div>
                        <x-progress :value="(int) $b['progress']" :text="$b['progress'].'%'" kind="budget" :label="$b['name'].' used'" />
                        <div class="pmm-cell-sub">{{ Money::format($b['spent']) }} of {{ Money::format($b['limit']) }}</div>
                    </div>
                @empty
                    <p class="text-muted mb-0">No budgets this month.</p>
                @endforelse
            </x-section>
        </div>
        <div class="col-lg-5">
            <x-section title="Goals" subtitle="Saved by the end of the month.">
                @forelse ($plan['goals'] as $g)
                    <div class="py-2">
                        <div class="d-flex justify-content-between gap-2"><span class="pmm-cell-title text-truncate">{{ $g['name'] }}</span><span class="fs-sm text-nowrap">{{ Money::format($g['saved']) }} of {{ Money::format($g['target']) }}</span></div>
                        <x-progress :value="min(100, (int) $g['progress'])" :text="$g['progress'].'%'" :label="$g['name'].' progress'" />
                    </div>
                @empty
                    <p class="text-muted mb-0">No goals this month.</p>
                @endforelse
            </x-section>
        </div>
    </div>

    @if ($frozen && $revisions->isNotEmpty())
        <x-section title="Revision history" subtitle="Who changed this snapshot and when. Previous versions can be viewed, never restored or edited." class="mb-3">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">When</th><th scope="col">Change</th><th scope="col">By</th><th scope="col">Reason</th><th scope="col"><span class="visually-hidden">Compare</span></th></tr></thead>
                    <tbody>
                        @foreach ($revisions as $rev)
                            <tr>
                                <td class="text-nowrap">{{ Display::dateTime($rev->created_at) }}</td>
                                <td>{{ $rev->from_version === $rev->to_version ? 'Lines removed (record deleted permanently)' : 'Version '.$rev->from_version.' → '.$rev->to_version }}</td>
                                <td>{{ (string) $rev->recalculated_by === $userId ? 'You' : '—' }}</td>
                                <td>{{ $rev->reason ?? '—' }}</td>
                                <td class="text-end">@if (! empty($rev->previous_figures['figures']))<x-button :href="route('workspace.snapshots.index', ['month' => $month, 'compare' => $rev->id])" variant="plain" size="sm">Compare</x-button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-section>
    @endif

    <x-section title="Snapshot history" subtitle="Your frozen months.">
        @if ($history->isEmpty())
            <p class="text-muted mb-0">No snapshots yet. The first one is made on the 5th of next month.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">Month</th><th scope="col">Snapshot</th><th scope="col" class="text-end">Income</th><th scope="col" class="text-end">Net expense</th><th scope="col" class="text-end">Savings</th><th scope="col" class="text-end">Net worth</th></tr></thead>
                    <tbody>
                        @foreach ($history as $s)
                            @php $key = sprintf('%04d-%02d', $s->period_year, $s->period_month); @endphp
                            <tr @class(['table-active' => $key === $month])>
                                <td><a href="{{ route('workspace.snapshots.index', ['month' => $key]) }}">{{ \Illuminate\Support\Carbon::parse($key.'-01')->format('F Y') }}</a></td>
                                <td><span class="ref">{{ $s->reference }}</span> <span class="fs-xs text-muted">v{{ $s->version }} · {{ $s->generated_by === 'system' ? 'automatic' : 'by you' }}</span></td>
                                <td class="text-end">{{ Money::format((string) $s->total_income) }}</td>
                                <td class="text-end">{{ Money::format((string) $s->total_expense) }}</td>
                                <td class="text-end"><x-money :amount="(string) $s->net_savings" /></td>
                                <td class="text-end"><x-money :amount="(string) $s->net_worth" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-section>
</x-layouts.app>
