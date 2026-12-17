{{-- One card: figures, details and recent transactions. --}}
<x-layouts.app :title="$card->name">
    <x-page-header :title="$card->name" :breadcrumbs="[['label' => 'Cards', 'href' => route('workspace.cards.index')], ['label' => $card->reference]]"
        :subtitle="\App\Services\Finance\CardManager::TYPES[$card->card_type].($card->card_last4 ? ' ••'.$card->card_last4 : '')">
        <x-slot:actions>
            @if ($card->status === 'active')
                @can('transactions.create')
                    <x-button :href="route('workspace.transactions.create', ['type' => 'expense', 'holding' => 'card:'.$card->id])" icon="icon-plus">Add expense</x-button>
                    @if ($card->card_type !== 'debit')
                        <x-button :href="route('workspace.transactions.create', ['type' => 'transfer', 'to' => 'card:'.$card->id])" variant="default" icon="icon-arrow-left-right">{{ $card->card_type === 'credit' ? 'Pay bill' : 'Load card' }}</x-button>
                    @endif
                @endcan
            @endif
            @if ($card->card_type !== 'debit')
                @can('reconciliation.create')<x-button :href="route('workspace.reconciliations.create', ['holding' => 'card:'.$card->id])" variant="default" icon="icon-square-check">Reconcile</x-button>@endcan
            @endif
            @can('cards.edit')<x-button :href="route('workspace.cards.edit', $card->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    @if ($card->status !== 'active')
        <x-alert tone="secondary">This card is {{ $card->status }}. It keeps its history and cannot be used for new entries.</x-alert>
    @endif

    @php
        $credit = $card->card_type === 'credit';
        $outstanding = (string) $card->current_outstanding;
        $limit = $card->credit_limit !== null ? (string) $card->credit_limit : null;
        $due = $credit ? \App\View\CardDue::next($card->payment_due_day, \App\Services\Obligations\Clock::today((string) $card->user_id)) : null;
    @endphp
    @if ($credit)
        {{-- Credit card, as on the design canvas: four figures above the activity. --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3"><x-stat-card label="Owed now" tone="expense"><x-money :amount="$outstanding" /></x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Available" tone="income">
            @if ($limit !== null)
            <x-money :amount="\App\Support\Money::subtract($limit, $outstanding)" /><x-slot:foot>of {{ \App\Support\Money::format($limit) }}</x-slot:foot>
            @else
            —
            @endif
            </x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Bill due" :tone="$due && $due['days'] <= 3 ? 'warning' : null">
            @if ($due && $card->status === 'active')
            {{ \App\View\Display::calendarDate($due['date']) }}<x-slot:foot>{{ $due['days'] === 0 ? 'today' : 'in '.$due['days'].' '.($due['days'] === 1 ? 'day' : 'days') }}</x-slot:foot>
            @else
            —
            @endif
            </x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Statement day">{{ $card->statement_day ?? '—' }}
            @if ($card->statement_day)
            <x-slot:foot>every month</x-slot:foot>
            @endif
            </x-stat-card></div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            @unless ($credit)
                <x-section class="mb-3"><div class="pmm-holding-card">@include('workspace.cards._figures', ['card' => $card])</div></x-section>
            @endunless
            <x-table label="Recent transactions" class="pmm-txn-list" title="Recent transactions" :empty="$recent->isEmpty()" :compact="true">
                @can('transactions.view')
                    <x-slot:actions><x-button :href="route('workspace.transactions.index', ['holding' => 'card:'.$card->id])" variant="plain" size="sm">View all</x-button></x-slot:actions>
                @endcan
                <x-slot:head>
                    <th scope="col">Date</th><th scope="col">Description</th><th scope="col">Category</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="text-end">Amount</th>
                </x-slot:head>
                @foreach ($recent as $transaction)
                    @include('workspace.transactions._row', ['transaction' => $transaction, 'actions' => false, 'hideHolding' => true])
                @endforeach
                <x-slot:emptyState><x-state kind="empty" icon="icon-credit-card" title="No transactions yet">Spends, refunds and payments for this card appear here.</x-state></x-slot:emptyState>
            </x-table>
            @include('workspace._related', ['type' => 'card', 'record' => $card])
        </div>
        <div class="col-xl-4">
            @if ($credit && $limit !== null)
                @php $used = \App\Support\Money::percentOf($outstanding, $limit); @endphp
                <x-section title="Limit used" class="mb-3">
                    <div class="fs-sm mb-2">{{ \App\Support\Money::format($outstanding) }} of {{ \App\Support\Money::format($limit) }}</div>
                    <x-progress :value="$used" :label="\App\Support\Money::format($outstanding).' of '.\App\Support\Money::format($limit)" kind="budget" :threshold="80" />
                </x-section>
            @endif
            <x-section title="Details">
                <dl class="pmm-meta mb-0">
                    <dt>Reference</dt><dd><span class="ref">{{ $card->reference }}</span></dd>
                    <dt>Type</dt><dd>{{ \App\Services\Finance\CardManager::TYPES[$card->card_type] }}</dd>
                    <dt>Bank</dt><dd>{{ $card->issuerBankInstitution?->name ?? '—' }}</dd>
                    <dt>Network</dt><dd>{{ $card->network ? \App\Services\Finance\CardManager::NETWORKS[$card->network] ?? '—' : '—' }}</dd>
                    @if ($card->card_type === 'debit')
                        <dt>Linked account</dt><dd>@if ($card->linkedAccount)<a href="{{ route('workspace.accounts.show', $card->linkedAccount->reference) }}">{{ $card->linkedAccount->name }}</a>@else — @endif</dd>
                    @else
                        <dt>Opening {{ $card->card_type === 'credit' ? 'outstanding' : 'balance' }}</dt>
                        <dd><x-money :amount="$card->card_type === 'credit' ? (string) $card->opening_outstanding : \App\Support\Money::negate((string) $card->opening_outstanding)" /> on {{ \App\View\Display::calendarDate($card->opening_outstanding_date) }}</dd>
                    @endif
                    @if ($card->card_type === 'credit')
                        <dt>Statement day</dt><dd>{{ $card->statement_day ?? '—' }}</dd>
                        <dt>Payment due day</dt><dd>{{ $card->payment_due_day ?? '—' }}</dd>
                        @if ($due && $card->status === 'active')
                            <dt>Next payment due</dt>
                            <dd>{{ \App\View\Display::calendarDate($due['date']) }} · <span @class(['text-danger fw-semibold' => $due['days'] <= 3])>{{ $due['days'] === 0 ? 'today' : 'in '.$due['days'].' '.($due['days'] === 1 ? 'day' : 'days') }}</span></dd>
                        @endif
                    @endif
                    <dt>Status</dt><dd><x-status-badge :status="$card->status" /></dd>
                    <dt>Added on</dt><dd>{{ \App\View\Display::dateTime($card->created_at) }}</dd>
                </dl>
            </x-section>
        </div>
    </div>
</x-layouts.app>
