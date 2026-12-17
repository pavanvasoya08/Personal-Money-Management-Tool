{{--
    Cards (prototype: Cards). Credit cards show outstanding against the limit; prepaid cards their available
    balance; debit cards the account they spend from.
--}}
<x-layouts.app title="Cards">
    <x-page-header title="Cards">
        @can('cards.create')
            <x-slot:actions>
                <x-button :href="route('workspace.cards.create', ['type' => 'debit'])" variant="default" icon="icon-plus">Debit card</x-button>
                <x-button :href="route('workspace.cards.create', ['type' => 'prepaid'])" variant="default" icon="icon-plus">Prepaid card</x-button>
                <x-button :href="route('workspace.cards.create')" icon="icon-plus">Credit card</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    @if (! $bin && $figures['count'] > 0)
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3"><x-stat-card label="Total owed" tone="expense">{{ \App\Support\Money::format($figures['owed']) }}<x-slot:foot>{{ $figures['count'] }} {{ \Illuminate\Support\Str::plural('credit card', $figures['count']) }}</x-slot:foot></x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Total limit">{{ \App\Support\Money::format($figures['limit']) }}</x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Available" tone="income">{{ \App\Support\Money::format($figures['available']) }}</x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Next bill" :tone="$figures['next'] && $figures['next']['due']['days'] <= 3 ? 'warning' : null">
            @if ($figures['next'])
            {{ \App\View\Display::calendarDate($figures['next']['due']['date']) }}<x-slot:foot>{{ $figures['next']['card'] }}</x-slot:foot>
            @else
            —
            @endif
            </x-stat-card></div>
        </div>
    @endif

    <div class="pmm-card pmm-table-top mb-3">
    <div class="pmm-table-tabs">@include('workspace._bin-switch', ['route' => 'workspace.cards.index', 'label' => 'All cards', 'module' => 'cards'])</div>
    <form method="GET" class="pmm-table-toolbar" role="search">
        @if ($bin)<input type="hidden" name="view" value="deleted">@endif
        <div class="pmm-search"><i class="icon-search" aria-hidden="true"></i><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name, reference or last 4 digits…" aria-label="Search cards"></div>
        <select name="type" class="form-select w-auto" aria-label="Card type" data-auto-submit>
            <option value="">Type: All</option>
            @foreach (\App\Services\Finance\CardManager::TYPES as $value => $label)<option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>@endforeach
        </select>
        <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
            <option value="">Status: All</option>
            @foreach (\App\Services\Finance\CardManager::STATUSES as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
        </select>
        <button type="submit" class="btn btn-default"><i class="icon-funnel" aria-hidden="true"></i><span>Apply</span></button>
    </form>
    </div>

    @if ($cards->isEmpty())
        <x-section>
            @if (request()->hasAny(['q', 'type', 'status']))
                <x-state kind="no-results">No cards match your search or filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted cards appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-credit-card" title="No cards yet">Add your credit, debit and prepaid cards. A debit card needs its bank account first.
                    @can('cards.create')<x-slot:action><x-button :href="route('workspace.cards.create')" icon="icon-plus">Add credit card</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-section>
    @else
        <div class="row g-3 mb-3">
            @foreach ($cards as $card)
                <div class="col-md-6 col-xl-4">
                    <div class="pmm-card pmm-card-body pmm-holding-card">
                        <div class="pmm-holding-head">
                            <div class="min-w-0">
                                @if ($bin)
                                    <div class="pmm-holding-name">{{ $card->name }}</div>
                                @else
                                    <a class="pmm-holding-name" href="{{ route('workspace.cards.show', $card->reference) }}">{{ $card->name }}</a>
                                @endif
                                <div class="pmm-cell-sub">{{ \App\Services\Finance\CardManager::TYPES[$card->card_type] }}@if ($card->network) · {{ \App\Services\Finance\CardManager::NETWORKS[$card->network] ?? '' }}@endif @if ($card->card_last4) · ••{{ $card->card_last4 }}@endif</div>
                            </div>
                            <x-status-badge :status="$card->status" />
                        </div>
                        @include('workspace.cards._figures', ['card' => $card])
                        <div class="d-flex align-items-center justify-content-between mt-auto">
                            <span class="ref">{{ $card->reference }}</span>
                            @if ($bin)
                                @include('workspace._bin-actions', ['module' => 'cards', 'key' => $card->reference, 'name' => $card->name,
                                    'restore' => route('workspace.cards.restore', $card->reference), 'force' => route('workspace.cards.force-delete', $card->reference)])
                            @else
                                <x-dropdown-actions :label="'Actions for '.$card->name">
                                    <x-dropdown-item :href="route('workspace.cards.show', $card->reference)" icon="icon-eye">View</x-dropdown-item>
                                    @can('transactions.view')<x-dropdown-item :href="route('workspace.transactions.index', ['holding' => 'card:'.$card->id])" icon="icon-list">Transactions</x-dropdown-item>@endcan
                                    @can('cards.edit')<x-dropdown-item :href="route('workspace.cards.edit', $card->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                                </x-dropdown-actions>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="pmm-table-footer pmm-grid-footer"><x-table.pagination :paginator="$cards" /></div>
    @endif
</x-layouts.app>
