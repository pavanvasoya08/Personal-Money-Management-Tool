{{--
    Personal financial dashboard. The full dashboard arrives in Phase 10; Phase 9 adds what is waiting and coming
    up. Expected amounts are labelled as expected and never mixed with actual figures.
--}}
@php $o = $overview; $w = $o['waiting']; @endphp
<x-layouts.app title="Dashboard">
    <x-page-header :title="'Welcome, '.\Illuminate\Support\Str::before($user->full_name, ' ')" subtitle="Your private financial workspace. Only you can see it." />
    <x-alert tone="secondary" icon="icon-shield"><strong>Private by design.</strong> No administrator — including the Super Admin — can see the financial records in your workspace.</x-alert>

    <div class="row g-3 mb-3">
        @can('recurring.view')
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Recurring to confirm" icon="icon-repeat" tone="primary">{{ $w['recurring'] }}<x-slot:foot>Nothing counts until you confirm</x-slot:foot></x-stat-card></div>
        @endcan
        @can('subscriptions.view')
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Subscriptions to pay" icon="icon-tv" tone="warning">{{ $w['subscriptions'] }}<x-slot:foot>Paid in {{ $o['subscriptions_paid']['label'] }}: {{ \App\Support\Money::format($o['subscriptions_paid']['amount']) }}</x-slot:foot></x-stat-card></div>
        @endcan
        @can('emi.view')
            <div class="col-sm-6 col-xl-3"><x-stat-card label="EMI installments due" icon="icon-hand-coins" tone="info">{{ $w['emi'] }}</x-stat-card></div>
        @endcan
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Overdue" icon="icon-clock-alert" tone="expense">{{ $w['overdue'] }}<x-slot:foot>Past their date and not settled</x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <x-section title="Waiting and coming up" subtitle="Next 30 days. Amounts are expected until you record them.">
                @forelse ($o['items'] as $item)
                    <a href="{{ $item['url'] }}" class="pmm-upcoming-item">
                        <span class="pmm-notif-icon tone-{{ $item['overdue'] ? 'expense' : ($item['action'] ? 'warning' : 'info') }}" aria-hidden="true"><i class="{{ $item['icon'] }}"></i></span>
                        <span class="min-w-0 flex-grow-1">
                            <span class="pmm-cell-title d-block">{{ $item['name'] }}</span>
                            <span class="pmm-cell-sub">{{ $item['what'] }} · {{ \App\View\Display::calendarDate($item['date']) }}@if ($item['overdue']) · <span class="text-danger">overdue</span>@endif</span>
                        </span>
                        <span class="text-nowrap fw-semibold">{{ \App\Support\Money::format($item['amount']) }}</span>
                    </a>
                @empty
                    <x-state kind="empty" icon="icon-calendar-check" title="Nothing waiting">No renewals, installments, loans or recurring entries in the next 30 days.</x-state>
                @endforelse
            </x-section>
        </div>
        <div class="col-lg-4">
            @can('recurring.view')
                <x-section title="Recently confirmed">
                    @forelse ($o['recent'] as $r)
                        <div class="d-flex justify-content-between gap-2 py-1">
                            <span class="min-w-0"><span class="d-block">{{ $r->name }}</span><a class="ref fs-xs" href="{{ route('workspace.transactions.show', $r->reference) }}">{{ $r->reference }}</a></span>
                            <x-money :amount="(string) $r->amount" :type="$r->type" />
                        </div>
                    @empty
                        <p class="text-muted mb-0">Recurring entries you confirm appear here.</p>
                    @endforelse
                </x-section>
            @endcan
            <x-section title="Quick links" class="mt-3">
                <div class="d-flex flex-wrap gap-2">
                    @can('transactions.view')<x-button :href="route('workspace.transactions.index')" variant="default" size="sm" icon="icon-arrow-left-right">Transactions</x-button>@endcan
                    @can('subscriptions.view')<x-button :href="route('workspace.subscriptions.index')" variant="default" size="sm" icon="icon-tv">Subscriptions</x-button>@endcan
                    @can('emi.view')<x-button :href="route('workspace.emi.index')" variant="default" size="sm" icon="icon-hand-coins">EMI</x-button>@endcan
                    @can('loans.view')<x-button :href="route('workspace.loans.index')" variant="default" size="sm" icon="icon-users">Lending</x-button>@endcan
                </div>
                <p class="fs-sm text-muted mt-3 mb-0">Net worth, charts and the financial calendar arrive with the full dashboard.</p>
            </x-section>
        </div>
    </div>
</x-layouts.app>
