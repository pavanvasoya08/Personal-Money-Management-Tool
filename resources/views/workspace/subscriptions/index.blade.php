{{--
    Subscription overview and list (MRD Part 14), as on the design canvas: monthly and yearly cost (estimates,
    labelled so) and the next renewal, then the list. Nothing here creates a transaction.
--}}
<x-layouts.app title="Subscriptions">
    <x-page-header title="Subscriptions" subtitle="Streaming, software, phone plans and memberships. Nothing is paid automatically: you record each payment when it is charged.">
        @can('subscriptions.create')
            <x-slot:actions><x-button :href="route('workspace.subscriptions.create')" icon="icon-plus">Add subscription</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    @unless ($bin)
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Monthly cost"><x-money :amount="$summary['monthly']" /><x-slot:foot>{{ $summary['active'] }} active · estimate</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Yearly cost"><x-money :amount="$summary['yearly']" /><x-slot:foot>estimate</x-slot:foot></x-stat-card></div>
            @php $next = $summary['next']; @endphp
            <div class="col-sm-6 col-xl-4"><x-stat-card label="Next renewal" :tone="$next && $next->next_renewal_date->format('Y-m-d') <= $today ? 'warning' : null">
            @if ($next)
            {{ \App\View\Display::calendarDate($next->next_renewal_date->format('Y-m-d')) }}<x-slot:foot>{{ $next->name }} · {{ \App\Support\Money::format((string) $next->amount) }}</x-slot:foot>
            @else
            —
            @endif
            </x-stat-card></div>
        </div>
    @endunless

    @include('workspace._bin-note')

    <x-table label="Subscriptions" :empty="$subscriptions->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.subscriptions.index', 'label' => 'All subscriptions', 'module' => 'subscriptions'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search subscriptions" :keep="['per_page', 'view']">
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    @foreach (\App\Services\Obligations\SubscriptionManager::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Service</th>
            <th scope="col">Plan</th>
            <th scope="col">Pays from</th>
            <th scope="col">Next renewal</th>
            <th scope="col" class="text-end">Amount</th>
            <th scope="col">Status</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($subscriptions as $s)
            <tr>
                <td data-label="Subscription">
                    @if ($bin)
                        <span class="pmm-cell-title">{{ $s->name }}</span>
                    @else
                        <a class="pmm-cell-title" href="{{ route('workspace.subscriptions.show', $s->reference) }}">{{ $s->name }}</a>
                    @endif
                    <div class="pmm-cell-sub">{{ $s->category?->name }}{{ $s->contact ? ' · '.$s->contact->name : '' }}</div>
                </td>
                <td data-label="Plan">{{ $s->billing_cycle === 'custom_days' ? 'Every '.$s->cycle_days.' days' : \App\Support\Recurrence::BILLING_CYCLES[$s->billing_cycle] }}</td>
                <td data-label="Pays from">{{ $s->paymentAccount?->name ?? $s->paymentCard?->name ?? '—' }}</td>
                <td data-label="Next renewal" class="text-nowrap">{{ $s->status === 'cancelled' ? '—' : \App\View\Display::calendarDate($s->next_renewal_date->format('Y-m-d')) }}</td>
                <td data-label="Amount" class="text-end text-nowrap"><x-money :amount="(string) $s->amount" /></td>
                <td data-label="Status"><x-status-badge :status="$s->status" /></td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'subscriptions', 'key' => $s->reference, 'name' => $s->name,
                            'restore' => route('workspace.subscriptions.restore', $s->reference), 'force' => route('workspace.subscriptions.force-delete', $s->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$s->name">
                            <x-dropdown-item :href="route('workspace.subscriptions.show', $s->reference)" icon="icon-eye">View and record payment</x-dropdown-item>
                            @can('subscriptions.edit')<x-dropdown-item :href="route('workspace.subscriptions.edit', $s->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                        </x-dropdown-actions>
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'status']))
                <x-state kind="no-results">No subscriptions match your search or filters.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted subscriptions appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-tv" title="No subscriptions yet">Add the services you pay for regularly to see what they cost and when they renew.
                    @can('subscriptions.create')<x-slot:action><x-button :href="route('workspace.subscriptions.create')" icon="icon-plus">Add subscription</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$subscriptions" /></x-slot:footer>
    </x-table>
</x-layouts.app>
