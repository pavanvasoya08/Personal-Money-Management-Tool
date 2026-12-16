{{--
    Money lent and borrowed (MRD Part 14). Outstanding figures come from the linked transactions; principal is
    never income or expense.
--}}
<x-layouts.app title="Lending and borrowing">
    <x-page-header title="Lending and borrowing" subtitle="Money you lent to people and money you borrowed. Only interest (and fees you pay) counts as income or expense.">
        @can('loans.create')
            <x-slot:actions>
                <x-button :href="route('workspace.loans.create', ['direction' => 'borrowed'])" variant="default" icon="icon-log-in">I borrowed</x-button>
                <x-button :href="route('workspace.loans.create', ['direction' => 'lent'])" icon="icon-plus">I lent</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @unless ($bin)
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Owed to you (receivable)" icon="icon-hand-coins" tone="income"><x-money :amount="$totals['lent']" /><x-slot:foot>Principal still to come back</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-4"><x-stat-card label="You owe (payable)" icon="icon-landmark" tone="expense"><x-money :amount="$totals['borrowed']" /><x-slot:foot>Principal still to repay</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Overdue" icon="icon-clock-alert" tone="warning">{{ $totals['overdue'] }}<x-slot:foot>Past their due date and not settled</x-slot:foot></x-stat-card></div>
        </div>
    @endunless

    @include('workspace._bin-note')

    <x-table label="Loans" :empty="$loans->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.loans.index', 'label' => 'All loans', 'module' => 'loans'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search person or reference…" :keep="['per_page', 'view']">
                <select name="direction" class="form-select w-auto" aria-label="Direction" data-auto-submit>
                    <option value="">Lent and borrowed</option>
                    <option value="lent" @selected($direction === 'lent')>Lent</option>
                    <option value="borrowed" @selected($direction === 'borrowed')>Borrowed</option>
                </select>
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    @foreach (\App\Services\Obligations\LoanManager::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Person</th>
            <th scope="col">Reference</th>
            <th scope="col">Type</th>
            <th scope="col" class="text-end">Amount</th>
            <th scope="col" class="text-end">Outstanding</th>
            <th scope="col">Due</th>
            <th scope="col">Status</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($loans as $loan)
            @php $f = $figures[$loan->id]; @endphp
            <tr>
                <td data-label="Person">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $loan->contact?->name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.loans.show', $loan->reference) }}">{{ $loan->contact?->name }}</a>
                    @endif
                    <div class="pmm-cell-sub">{{ \App\View\Display::date($loan->occurred_at) }}</div>
                </td>
                <td data-label="Reference"><span class="ref">{{ $loan->reference }}</span></td>
                <td data-label="Type"><x-badge :tone="$loan->direction === 'lent' ? 'info' : 'warning'">{{ $loan->direction === 'lent' ? 'Lent' : 'Borrowed' }}</x-badge></td>
                <td data-label="Amount" class="text-end text-nowrap"><x-money :amount="$f['principal']" /></td>
                <td data-label="Outstanding" class="text-end text-nowrap"><x-money :amount="$f['outstanding']" /></td>
                <td data-label="Due" class="text-nowrap">
                    {{ $loan->due_date ? \App\View\Display::calendarDate($loan->due_date->format('Y-m-d')) : '—' }}
                    @if ($f['overdue'])<div><x-badge tone="danger" :dot="true">Overdue</x-badge></div>@endif
                </td>
                <td data-label="Status"><x-status-badge :status="$f['status']" :label="\App\Services\Obligations\LoanManager::STATUSES[$f['status']]" /></td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'loans', 'key' => $loan->reference, 'name' => $loan->reference,
                            'restore' => route('workspace.loans.restore', $loan->reference), 'force' => route('workspace.loans.force-delete', $loan->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$loan->reference">
                            <x-dropdown-item :href="route('workspace.loans.show', $loan->reference)" icon="icon-eye">View and record repayment</x-dropdown-item>
                            @can('loans.edit')<x-dropdown-item :href="route('workspace.loans.edit', $loan->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                        </x-dropdown-actions>
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'direction', 'status']))
                <x-state kind="no-results">No loans match your search or filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted loans appear here with their entries.</x-state>
            @else
                <x-state kind="empty" icon="icon-users" title="No money lent or borrowed">Record money you lend to or borrow from someone, then each repayment as it happens.
                    @can('loans.create')<x-slot:action><x-button :href="route('workspace.loans.create')" icon="icon-plus">I lent money</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$loans" /></x-slot:footer>
    </x-table>
</x-layouts.app>
