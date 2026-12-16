{{--
    Recurring transactions: what is waiting for confirmation, what is expected in the next 30 days (a forecast,
    never counted) and the list of rules. Only a confirmed occurrence becomes a transaction.
--}}
@php $types = \App\Services\Obligations\RecurringManager::TYPES; @endphp
<x-layouts.app title="Recurring transactions">
    <x-page-header title="Recurring transactions" subtitle="Salary, rent, bills and other repeating entries. On each due date they wait for you; nothing is recorded until you confirm.">
        @can('recurring.create')
            <x-slot:actions>
                <x-button :href="route('workspace.recurring.create', ['type' => 'income'])" variant="default" icon="icon-arrow-down-left">Recurring income</x-button>
                <x-button :href="route('workspace.recurring.create', ['type' => 'expense'])" icon="icon-plus">Recurring expense</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @unless ($bin)
        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <x-section title="Waiting for you" :subtitle="$pending->isEmpty() ? null : 'Confirm what actually happened, or skip it.'">
                    @forelse ($pending as $o)
                        <div class="d-flex justify-content-between align-items-center gap-2 py-1 flex-wrap">
                            <div class="min-w-0">
                                <a class="pmm-cell-title" href="{{ route('workspace.recurring.show', $o->reference) }}">{{ $o->name }}</a>
                                <div class="pmm-cell-sub">{{ $types[$o->txn_type] }} · {{ \App\View\Display::calendarDate((string) $o->due_date) }}@if ((string) $o->due_date < $today) · <span class="text-danger">overdue</span>@endif · expected {{ \App\Support\Money::format((string) $o->amount) }}</div>
                            </div>
                            @can('recurring.edit')<x-button :href="route('workspace.recurring.confirm-form', [$o->reference, $o->id])" size="sm" icon="icon-check">Confirm</x-button>@endcan
                        </div>
                    @empty
                        <p class="text-muted mb-0">Nothing is waiting for confirmation.</p>
                    @endforelse
                </x-section>
            </div>
            <div class="col-lg-6">
                <x-section title="Next 30 days" subtitle="A forecast from your rules; never counted in balances or totals.">
                    @forelse ($upcoming as $u)
                        <div class="d-flex justify-content-between align-items-center gap-2 py-1">
                            <div class="min-w-0"><a class="pmm-cell-title" href="{{ route('workspace.recurring.show', $u['reference']) }}">{{ $u['name'] }}</a>
                                <div class="pmm-cell-sub">{{ \App\View\Display::calendarDate($u['date']) }} · {{ $types[$u['type']] }}</div></div>
                            <span @class(['text-nowrap', 'text-income' => $u['type'] === 'income'])>{{ \App\Support\Money::format($u['amount']) }}</span>
                        </div>
                    @empty
                        <p class="text-muted mb-0">Nothing expected in the next 30 days.</p>
                    @endforelse
                </x-section>
            </div>
        </div>
    @endunless

    @include('workspace._bin-note')

    <x-table label="Recurring transactions" :empty="$rules->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.recurring.index', 'label' => 'All recurring', 'module' => 'recurring'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search name or reference…" :keep="['per_page', 'view']">
                <select name="type" class="form-select w-auto" aria-label="Type" data-auto-submit>
                    <option value="">Type: All</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    @foreach (\App\Services\Obligations\RecurringManager::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Name</th>
            <th scope="col">Reference</th>
            <th scope="col">Type</th>
            <th scope="col" class="text-end">Usual amount</th>
            <th scope="col">Repeats</th>
            <th scope="col">Next</th>
            <th scope="col">Status</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($rules as $r)
            <tr>
                <td data-label="Name">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $r->name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.recurring.show', $r->reference) }}">{{ $r->name }}</a>
                    @endif
                </td>
                <td data-label="Reference"><span class="ref">{{ $r->reference }}</span></td>
                <td data-label="Type"><x-txn-type-badge :type="$r->txn_type" /></td>
                <td data-label="Usual amount" class="text-end text-nowrap"><x-money :amount="(string) $r->amount" :type="$r->txn_type" /></td>
                <td data-label="Repeats">{{ $r->interval > 1 ? 'Every '.$r->interval.' '.['daily' => 'days', 'weekly' => 'weeks', 'monthly' => 'months', 'quarterly' => 'quarters', 'yearly' => 'years'][$r->frequency] : \App\Support\Recurrence::RULE_FREQUENCIES[$r->frequency] }}</td>
                <td data-label="Next" class="text-nowrap">{{ $r->next_due_date ? \App\View\Display::calendarDate($r->next_due_date->format('Y-m-d')) : '—' }}</td>
                <td data-label="Status"><x-status-badge :status="$r->status" /></td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'recurring', 'key' => $r->reference, 'name' => $r->name,
                            'restore' => route('workspace.recurring.restore', $r->reference), 'force' => route('workspace.recurring.force-delete', $r->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$r->name">
                            <x-dropdown-item :href="route('workspace.recurring.show', $r->reference)" icon="icon-eye">View</x-dropdown-item>
                            @can('recurring.edit')<x-dropdown-item :href="route('workspace.recurring.edit', $r->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                        </x-dropdown-actions>
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'type', 'status']))
                <x-state kind="no-results">Nothing matches your search or filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted recurring transactions appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-repeat" title="No recurring transactions yet">Set up your salary, rent or regular bills once; each due date then waits for you to confirm what actually happened.
                    @can('recurring.create')<x-slot:action><x-button :href="route('workspace.recurring.create')" icon="icon-plus">Add recurring transaction</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rules" /></x-slot:footer>
    </x-table>
</x-layouts.app>
