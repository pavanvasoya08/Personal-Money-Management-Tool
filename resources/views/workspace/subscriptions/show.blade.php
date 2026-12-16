{{--
    One subscription: its open charge(s) with the payment form and skip, pause / resume / cancel, and the charge
    history with every payment (each one an expense in Transactions).
--}}
@php
    $s = $subscription;
    $canEdit = auth()->user()->can('update', $s);
    $cycle = $s->billing_cycle === 'custom_days' ? 'every '.$s->cycle_days.' days' : strtolower(\App\Support\Recurrence::BILLING_CYCLES[$s->billing_cycle]);
    $charge = $open->first();
@endphp
<x-layouts.app :title="$s->name">
    <x-page-header :title="$s->name" :breadcrumbs="[['label' => 'Subscriptions', 'href' => route('workspace.subscriptions.index')], ['label' => $s->reference]]"
        :subtitle="\App\Support\Money::format((string) $s->amount).' '.$cycle.($s->contact ? ' · '.$s->contact->name : '')">
        <x-slot:actions>
            @if ($canEdit)
                @if ($s->status === 'active')
                    <form method="POST" action="{{ route('workspace.subscriptions.status', [$s->reference, 'pause']) }}">@csrf<x-button type="submit" variant="default" icon="icon-pause">Pause</x-button></form>
                @endif
                @if ($s->status !== 'cancelled')
                    <x-button variant="default" icon="icon-circle-x" data-bs-toggle="modal" data-bs-target="#cancel-subscription">Cancel subscription</x-button>
                @endif
                <x-button :href="route('workspace.subscriptions.edit', $s->reference)" variant="default" icon="icon-pencil">Edit</x-button>
            @endif
            @can('subscriptions.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-subscription">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    @if ($s->status !== 'active')
        <x-alert :tone="$s->status === 'paused' ? 'warning' : 'secondary'">
            This subscription is {{ $s->status }}: no new renewals are opened. Payments already recorded stay as they are.
            @if ($canEdit)
                <form method="POST" action="{{ route('workspace.subscriptions.status', [$s->reference, 'resume']) }}" class="d-flex flex-wrap align-items-end gap-2 mt-2" novalidate>
                    @csrf
                    @if ($open->isEmpty())
                        <x-form.input type="date" name="next_renewal_date" label="Next renewal" :value="$today" col="mb-0" />
                    @endif
                    <x-button type="submit" variant="default" icon="icon-play">Resume</x-button>
                </form>
            @endif
        </x-alert>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Price" icon="icon-tv" tone="primary"><x-money :amount="(string) $s->amount" /><x-slot:foot>{{ ucfirst($cycle) }} · about {{ \App\Support\Money::format($monthly) }} a month (estimate)</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Next renewal" icon="icon-calendar" tone="info">{{ $s->status === 'cancelled' ? '—' : \App\View\Display::calendarDate($s->next_renewal_date->format('Y-m-d')) }}<x-slot:foot><x-status-badge :status="$s->status" /></x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Paid so far" icon="icon-receipt" tone="expense"><x-money :amount="$paidTotal" /><x-slot:foot>Recorded payments</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Category" icon="icon-tag" tone="primary">{{ $s->category?->name }}<x-slot:foot>{{ $s->paymentCard?->name ?? $s->paymentAccount?->name ?? 'Paid from: chosen each time' }}</x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3">
        @if ($canEdit && $charge)
            <div class="col-lg-5">
                @php $left = \App\Support\Money::subtract((string) $charge->amount_due, (string) $charge->amount_paid); @endphp
                <x-section :title="'Renewal of '.\App\View\Display::calendarDate($charge->period_start->format('Y-m-d'))" :subtitle="'Due '.\App\Support\Money::format((string) $charge->amount_due).(\App\Support\Money::compare((string) $charge->amount_paid, '0') > 0 ? ' · '.\App\Support\Money::format((string) $charge->amount_paid).' paid' : '')">
                    @if ($charge->status === 'overdue')<x-alert tone="danger" class="mb-3">Past its renewal date and not paid yet.</x-alert>@endif
                    <form method="POST" action="{{ route('workspace.subscriptions.pay', $s->reference) }}" novalidate data-obligation-form>
                        @csrf
                        <input type="hidden" name="charge" value="{{ $charge->id }}">
                        @include('workspace._duplicate-warning', ['cancel' => route('workspace.subscriptions.show', $s->reference)])
                        <div class="row g-3">
                            <x-form.currency name="amount" label="Amount paid" :value="$left" :required="true" col="col-sm-6" />
                            <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" :required="true" col="col-sm-6" />
                        </div>
                        <x-form.select name="holding" label="Paid from" :options="$holdings" :value="$defaultHolding" :required="true" placeholder="Choose an account or card" />
                        <x-form.select name="category_id" label="Category" :options="$categories" :value="$s->category_id" :placeholder="null" />
                        <x-form.input name="description" label="Description" :value="$s->name.' · '.\App\View\Display::calendarDate($charge->period_start->format('Y-m-d'))" maxlength="255" />
                        <div class="d-flex flex-wrap gap-2">
                            <x-button type="submit" icon="icon-check" data-loading-text="Saving…">Record payment</x-button>
                        </div>
                    </form>
                    @if (\App\Support\Money::compare((string) $charge->amount_paid, '0') === 0)
                        <form method="POST" action="{{ route('workspace.subscriptions.skip', [$s->reference, $charge->id]) }}" class="mt-2">@csrf<x-button type="submit" variant="plain" icon="icon-skip-forward">Skip this renewal (nothing recorded)</x-button></form>
                    @endif
                </x-section>
            </div>
        @endif
        <div class="{{ $canEdit && $charge ? 'col-lg-7' : 'col-12' }}">
            <x-section title="Renewals and payments">
                @if ($charges->isEmpty())
                    <p class="text-muted mb-0">The first renewal opens {{ \App\Services\Obligations\Clock::reminderTiming((string) $s->user_id)['lead'] }} days before {{ \App\View\Display::calendarDate($s->next_renewal_date->format('Y-m-d')) }}.</p>
                @else
                    <div class="table-responsive">
                        <table class="table pmm-table pmm-table-plain mb-0">
                            <thead><tr><th scope="col">Renewal</th><th scope="col" class="text-end">Due</th><th scope="col" class="text-end">Paid</th><th scope="col">Payments</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                @foreach ($charges as $c)
                                    <tr>
                                        <td class="text-nowrap">{{ \App\View\Display::calendarDate($c->period_start->format('Y-m-d')) }}<div class="pmm-cell-sub">to {{ \App\View\Display::calendarDate($c->period_end->format('Y-m-d')) }}</div></td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $c->amount_due) }}</td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $c->amount_paid) }}</td>
                                        <td>
                                            @foreach ($payments[$c->id] ?? [] as $p)
                                                <div class="fs-sm"><a class="ref" href="{{ route('workspace.transactions.show', $p->reference) }}">{{ $p->reference }}</a> {{ \App\View\Display::date((string) $p->occurred_at) }}</div>
                                            @endforeach
                                        </td>
                                        <td><x-status-badge :status="$c->status" :label="\App\Services\Obligations\SubscriptionManager::CHARGE_STATUSES[$c->status] ?? $c->status" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-section>
        </div>
    </div>

    <x-slot:drawers>
        @can('subscriptions.delete')
            <x-confirm-modal id="delete-subscription" :title="'Delete '.$s->name.'?'" :action="route('workspace.subscriptions.destroy', $s->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">The subscription and its renewals go to the Recycle Bin. Payments already recorded stay in Transactions as ordinary expenses.</x-confirm-modal>
        @endcan
        @if ($canEdit && $s->status !== 'cancelled')
            <x-confirm-modal id="cancel-subscription" :title="'Cancel '.$s->name.'?'" :action="route('workspace.subscriptions.status', [$s->reference, 'cancel'])" method="POST" confirm-label="Cancel subscription">No new renewals will open. Payments already recorded stay as they are; nothing is refunded or reversed. A renewal that is still open can be paid or skipped.</x-confirm-modal>
        @endif
    </x-slot:drawers>
    @include('workspace._related', ['type' => 'subscription', 'record' => $subscription])
</x-layouts.app>
