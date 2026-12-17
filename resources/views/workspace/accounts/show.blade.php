{{-- One account: balance, this month's income and expenses, details and recent transactions. --}}
<x-layouts.app :title="$account->name">
    <x-page-header :title="$account->name" :breadcrumbs="[['label' => 'Accounts', 'href' => route('workspace.accounts.index')], ['label' => $account->reference]]"
        :subtitle="$account->account_type === 'bank' ? ($account->bankInstitution?->name ?? 'Bank account') : 'Cash'">
        <x-slot:actions>
            @if ($account->status === 'active')
                @can('transactions.create')<x-button :href="route('workspace.transactions.create', ['type' => 'expense', 'holding' => 'account:'.$account->id])" icon="icon-plus">Add transaction</x-button>@endcan
            @endif
            @can('reconciliation.create')<x-button :href="route('workspace.reconciliations.create', ['holding' => 'account:'.$account->id])" variant="default" icon="icon-square-check">Reconcile</x-button>@endcan
            @can('accounts.edit')<x-button :href="route('workspace.accounts.edit', $account->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    @if ($account->status === 'closed')
        <x-alert tone="secondary">This account is closed. Its balance still counts, and it cannot be used for new entries. Edit it to reopen.</x-alert>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Current balance" icon="icon-wallet" tone="primary"><x-money :amount="(string) $account->current_balance" /><x-slot:foot>Completed transactions only</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card :label="'Income · '.$month['label']" icon="icon-arrow-down-left" tone="income"><x-money :amount="$totals['income']" /></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card :label="'Expenses · '.$month['label']" icon="icon-arrow-up-right" tone="expense"><x-money :amount="$totals['expense']" /><x-slot:foot>Transfers are not counted</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Opening balance" icon="icon-flag" tone="info"><x-money :amount="(string) $account->opening_balance" /><x-slot:foot>On {{ \App\View\Display::calendarDate($account->opening_balance_date) }}</x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <x-table label="Recent transactions" class="pmm-txn-list" title="Recent transactions" :empty="$recent->isEmpty()" :compact="true">
                @can('transactions.view')
                    <x-slot:actions><x-button :href="route('workspace.transactions.index', ['holding' => 'account:'.$account->id])" variant="plain" size="sm">View all</x-button></x-slot:actions>
                @endcan
                <x-slot:head>
                    <th scope="col">Date</th><th scope="col">Description</th><th scope="col">Category</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col" class="text-end">Amount</th>
                </x-slot:head>
                @foreach ($recent as $transaction)
                    @include('workspace.transactions._row', ['transaction' => $transaction, 'actions' => false, 'hideHolding' => true])
                @endforeach
                <x-slot:emptyState><x-state kind="empty" icon="icon-arrow-left-right" title="No transactions yet">Entries paid from or received into this account appear here.</x-state></x-slot:emptyState>
            </x-table>
            @include('workspace._related', ['type' => 'account', 'record' => $account])
        </div>
        <div class="col-xl-4">
            <x-section title="Details">
                <dl class="pmm-meta mb-0">
                    <dt>Reference</dt><dd><span class="ref">{{ $account->reference }}</span></dd>
                    <dt>Type</dt><dd>{{ $account->account_type === 'bank' ? (\App\Services\Finance\AccountManager::SUBTYPES[$account->bank_account_subtype] ?? 'Bank').' account' : 'Cash' }}</dd>
                    @if ($account->account_number_last4)<dt>Account number</dt><dd>•••• {{ $account->account_number_last4 }}</dd>@endif
                    <dt>Status</dt><dd><x-status-badge :status="$account->status" /></dd>
                    <dt>Net worth</dt><dd>{{ $account->include_in_net_worth ? 'Included' : 'Not included' }}</dd>
                    @if ($debitCards->isNotEmpty())
                        <dt>Debit cards</dt>
                        <dd>@foreach ($debitCards as $card)<div><a href="{{ route('workspace.cards.show', $card->reference) }}">{{ $card->name }}</a>@if ($card->card_last4) ••{{ $card->card_last4 }}@endif</div>@endforeach</dd>
                    @endif
                    @if ($account->notes)<dt>Notes</dt><dd style="white-space: pre-line">{{ $account->notes }}</dd>@endif
                    <dt>Added on</dt><dd>{{ \App\View\Display::dateTime($account->created_at) }}</dd>
                </dl>
            </x-section>
        </div>
    </div>
</x-layouts.app>
