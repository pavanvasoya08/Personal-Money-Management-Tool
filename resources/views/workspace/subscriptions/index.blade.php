{{--
    Subscription overview and list (MRD Part 14). Expected costs are estimates and are labelled so; "Paid this
    month" comes from recorded payments only. Nothing here creates a transaction.
--}}
<x-layouts.app title="Subscriptions">
    <x-page-header title="Subscriptions" subtitle="Streaming, software, phone plans and memberships. Nothing is paid automatically: you record each payment when it is charged.">
        @can('subscriptions.create')
            <x-slot:actions><x-button :href="route('workspace.subscriptions.create')" icon="icon-plus">Add subscription</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    @unless ($bin)
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Active subscriptions" icon="icon-tv" tone="primary">{{ $summary['active'] }}<x-slot:foot>{{ $summary['paused'] }} paused · {{ $summary['cancelled'] }} cancelled</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Expected monthly cost" icon="icon-calendar" tone="info"><x-money :amount="$summary['monthly']" /><x-slot:foot>Estimate · about {{ \App\Support\Money::format($summary['yearly']) }} a year</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-3"><x-stat-card :label="'Paid · '.$summary['month_label']" icon="icon-receipt" tone="expense"><x-money :amount="$summary['paid_month']" /><x-slot:foot>Recorded payments only</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl-3"><x-stat-card label="Waiting for payment" icon="icon-clock-alert" tone="warning">{{ $summary['open'] }}<x-slot:foot>{{ $summary['overdue'] }} overdue</x-slot:foot></x-stat-card></div>
        </div>

        @if ($upcoming->isNotEmpty() || $recent->isNotEmpty())
            <div class="row g-3 mb-3">
                <div class="col-lg-6">
                    <x-section title="Renewing in the next 30 days" subtitle="Expected; not recorded until you pay.">
                        @forelse ($upcoming as $s)
                            <div class="d-flex justify-content-between align-items-center gap-2 py-1">
                                <div class="min-w-0"><a class="pmm-cell-title" href="{{ route('workspace.subscriptions.show', $s->reference) }}">{{ $s->name }}</a>
                                    <div class="pmm-cell-sub">{{ \App\View\Display::calendarDate($s->next_renewal_date->format('Y-m-d')) }}@if ($s->next_renewal_date->format('Y-m-d') < $today) · <span class="text-danger">overdue</span>@endif</div></div>
                                <span class="text-nowrap">{{ \App\Support\Money::format((string) $s->amount) }}</span>
                            </div>
                        @empty
                            <p class="text-muted mb-0">Nothing renews in the next 30 days.</p>
                        @endforelse
                    </x-section>
                </div>
                <div class="col-lg-6">
                    <x-section title="Recent payments">
                        @forelse ($recent as $p)
                            <div class="d-flex justify-content-between align-items-center gap-2 py-1">
                                <div class="min-w-0"><a class="pmm-cell-title" href="{{ route('workspace.subscriptions.show', $p->subscription) }}">{{ $p->name }}</a>
                                    <div class="pmm-cell-sub">{{ \App\View\Display::dateTime((string) $p->occurred_at) }} · <a class="ref" href="{{ route('workspace.transactions.show', $p->reference) }}">{{ $p->reference }}</a></div></div>
                                <span class="text-nowrap">{{ \App\Support\Money::format((string) $p->amount_applied) }}</span>
                            </div>
                        @empty
                            <p class="text-muted mb-0">No payments recorded yet.</p>
                        @endforelse
                    </x-section>
                </div>
            </div>
        @endif
    @endunless

    @include('workspace._bin-note')

    <x-table label="Subscriptions" :empty="$subscriptions->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.subscriptions.index', 'label' => 'All subscriptions', 'module' => 'subscriptions'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search name or reference…" :keep="['per_page', 'view']">
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    @foreach (\App\Services\Obligations\SubscriptionManager::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Subscription</th>
            <th scope="col">Reference</th>
            <th scope="col" class="text-end">Price</th>
            <th scope="col">Billing</th>
            <th scope="col">Next renewal</th>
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
                <td data-label="Reference"><span class="ref">{{ $s->reference }}</span></td>
                <td data-label="Price" class="text-end text-nowrap"><x-money :amount="(string) $s->amount" /></td>
                <td data-label="Billing">{{ $s->billing_cycle === 'custom_days' ? 'Every '.$s->cycle_days.' days' : \App\Support\Recurrence::BILLING_CYCLES[$s->billing_cycle] }}</td>
                <td data-label="Next renewal" class="text-nowrap">{{ $s->status === 'cancelled' ? '—' : \App\View\Display::calendarDate($s->next_renewal_date->format('Y-m-d')) }}</td>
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
