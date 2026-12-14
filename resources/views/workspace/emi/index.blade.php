{{-- EMI plans: outstanding principal, installments due and each plan's progress. Card EMI principal is shown for tracking only. --}}
<x-layouts.app title="EMI">
    <x-page-header title="EMI" subtitle="Loans and card EMIs repaid in monthly installments. Only interest and fees count as expense; the principal lowers what you owe.">
        @can('emi.create')
            <x-slot:actions><x-button :href="route('workspace.emi.create')" icon="icon-plus">New EMI plan</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    @unless ($bin)
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Outstanding principal" icon="icon-landmark" tone="expense"><x-money :amount="$summary['liability']" /><x-slot:foot>Loans only; card EMIs are already in the card outstanding</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Installments due" icon="icon-calendar-clock" tone="warning">{{ (int) $summary['due']->n }}<x-slot:foot>{{ \App\Support\Money::format((string) $summary['due']->amount) }} still to pay · {{ (int) $summary['due']->overdue }} overdue</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Active plans" icon="icon-hand-coins" tone="primary">{{ $summary['active'] }}</x-stat-card></div>
        </div>
    @endunless

    @include('workspace._bin-note')

    <x-table label="EMI plans" :empty="$plans->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.emi.index', 'label' => 'All plans', 'module' => 'emi'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search name or reference…" :keep="['per_page', 'view']">
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    @foreach (\App\Services\Obligations\EmiManager::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Plan</th>
            <th scope="col">Reference</th>
            <th scope="col" class="text-end">EMI</th>
            <th scope="col">Installments</th>
            <th scope="col" class="text-end">Outstanding principal</th>
            <th scope="col">Next due</th>
            <th scope="col">Status</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($plans as $emi)
            @php $f = $figures[$emi->id]; @endphp
            <tr>
                <td data-label="Plan">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $emi->name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.emi.show', $emi->reference) }}">{{ $emi->name }}</a>
                    @endif
                    <div class="pmm-cell-sub">{{ \App\Services\Obligations\EmiManager::SOURCES[$emi->source] }} · {{ rtrim(rtrim((string) $emi->interest_rate_annual, '0'), '.') }}% a year</div>
                </td>
                <td data-label="Reference"><span class="ref">{{ $emi->reference }}</span></td>
                <td data-label="EMI" class="text-end text-nowrap"><x-money :amount="(string) $emi->emi_amount" /></td>
                <td data-label="Installments" class="text-nowrap">{{ $f['paid_installments'] }} of {{ $f['total_installments'] }} paid</td>
                <td data-label="Outstanding principal" class="text-end text-nowrap"><x-money :amount="$f['outstanding_principal']" /></td>
                <td data-label="Next due" class="text-nowrap">{{ $f['next_due'] ? \App\View\Display::calendarDate($f['next_due']) : '—' }}</td>
                <td data-label="Status"><x-status-badge :status="$emi->status" :label="\App\Services\Obligations\EmiManager::STATUSES[$emi->status] ?? $emi->status" /></td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'emi', 'key' => $emi->reference, 'name' => $emi->name,
                            'restore' => route('workspace.emi.restore', $emi->reference), 'force' => route('workspace.emi.force-delete', $emi->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$emi->name">
                            <x-dropdown-item :href="route('workspace.emi.show', $emi->reference)" icon="icon-eye">View schedule and pay</x-dropdown-item>
                            @can('emi.edit')<x-dropdown-item :href="route('workspace.emi.edit', $emi->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                        </x-dropdown-actions>
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'status']))
                <x-state kind="no-results">No EMI plans match your search or filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted EMI plans appear here with their entries.</x-state>
            @else
                <x-state kind="empty" icon="icon-hand-coins" title="No EMI plans yet">Add a home, car or personal loan, or a purchase converted to EMI on your credit card. The installment schedule is worked out for you.
                    @can('emi.create')<x-slot:action><x-button :href="route('workspace.emi.create')" icon="icon-plus">New EMI plan</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$plans" /></x-slot:footer>
    </x-table>
</x-layouts.app>
