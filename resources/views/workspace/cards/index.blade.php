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

    <x-table label="Cards" :empty="$cards->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.cards.index', 'label' => 'All cards', 'module' => 'cards'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search cards" :keep="['per_page', 'view']">
                <select name="type" class="form-select w-auto" aria-label="Card type" data-auto-submit>
                    <option value="">All types</option>
                    @foreach (\App\Services\Finance\CardManager::TYPES as $value => $label)<option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>@endforeach
                </select>
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">All statuses</option>
                    @foreach (\App\Services\Finance\CardManager::STATUSES as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Card</th>
            <th scope="col">Bank</th>
            <th scope="col" class="text-end">Owed</th>
            <th scope="col">Limit used</th>
            <th scope="col">Bill due</th>
            <th scope="col">Status</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($cards as $card)
            @php
                $outstanding = (string) $card->current_outstanding;
                $credit = $card->card_type === 'credit';
                $used = $credit && $card->credit_limit !== null ? \App\Support\Money::percentOf($outstanding, (string) $card->credit_limit) : null;
                $due = $credit && ! $bin ? \App\View\CardDue::next($card->payment_due_day, $today) : null;
            @endphp
            <tr>
                <td data-label="Card">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $card->name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.cards.show', $card->reference) }}">{{ $card->name }}</a>
                    @endif
                    <div class="pmm-cell-sub">{{ $card->card_last4 ? '•••• '.$card->card_last4 : \App\Services\Finance\CardManager::TYPES[$card->card_type] }}</div>
                </td>
                <td data-label="Bank">{{ $card->issuerBankInstitution?->name ?? ($card->card_type === 'debit' ? ($card->linkedAccount?->name ?? '—') : '—') }}</td>
                <td data-label="{{ $card->card_type === 'prepaid' ? 'Available' : 'Owed' }}" class="text-end text-nowrap">
                    @if ($card->card_type === 'prepaid')
                        <x-money :amount="\App\Support\Money::negate($outstanding)" />
                    @elseif ($credit)
                        <x-money :amount="$outstanding" />
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td data-label="Limit used" class="pmm-col-meter">
                    @if ($used !== null)
                        <div class="progress" role="progressbar" aria-label="Limit used: {{ $used }}%" aria-valuenow="{{ max(0, (int) $used) }}" aria-valuemin="0" aria-valuemax="100">
                            <div @class(['progress-bar', 'bg-over' => $used >= 100, 'bg-warn' => $used >= 80 && $used < 100, 'bg-primary-token' => $used < 80]) style="width: {{ min(max(0, (int) $used), 100) }}%"></div>
                        </div>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td data-label="Bill due" class="text-nowrap">{{ $due ? \App\View\Display::calendarDate($due['date']) : '—' }}</td>
                <td data-label="Status"><x-status-badge :status="$card->status" /></td>
                <td class="col-actions">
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
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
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
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$cards" /></x-slot:footer>
    </x-table>
</x-layouts.app>
