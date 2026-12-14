{{--
    One recurring transaction: what it records, the next dates, occurrences waiting for confirmation and the
    history (confirmed ones link to their transaction).
--}}
@php
    $r = $rule;
    $canEdit = auth()->user()->can('update', $r);
    $types = \App\Services\Obligations\RecurringManager::TYPES;
@endphp
<x-layouts.app :title="$r->name">
    <x-page-header :title="$r->name" :breadcrumbs="[['label' => 'Recurring transactions', 'href' => route('workspace.recurring.index')], ['label' => $r->reference]]"
        :subtitle="$types[$r->txn_type].' · '.$labels['frequency'].' from '.\App\View\Display::calendarDate($r->start_date->format('Y-m-d')).($r->end_date ? ' to '.\App\View\Display::calendarDate($r->end_date->format('Y-m-d')) : '')">
        <x-slot:actions>
            @if ($canEdit)
                @if ($r->status === 'active')
                    <form method="POST" action="{{ route('workspace.recurring.status', [$r->reference, 'pause']) }}">@csrf<x-button type="submit" variant="default" icon="icon-pause">Pause</x-button></form>
                @elseif ($r->status === 'paused')
                    <form method="POST" action="{{ route('workspace.recurring.status', [$r->reference, 'resume']) }}">@csrf<x-button type="submit" variant="default" icon="icon-play">Resume</x-button></form>
                @endif
                @if ($r->status !== 'ended')
                    <x-button variant="default" icon="icon-circle-stop" data-bs-toggle="modal" data-bs-target="#end-rule">End</x-button>
                @endif
                <x-button :href="route('workspace.recurring.edit', $r->reference)" variant="default" icon="icon-pencil">Edit</x-button>
            @endif
            @can('recurring.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-rule">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Usual amount" icon="icon-repeat" tone="primary"><x-money :amount="(string) $r->amount" :type="$r->txn_type" /><x-slot:foot>Expected; confirmed amounts can differ</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Next date" icon="icon-calendar" tone="info">{{ $r->next_due_date ? \App\View\Display::calendarDate($r->next_due_date->format('Y-m-d')) : '—' }}<x-slot:foot><x-status-badge :status="$r->status" /></x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card :label="$r->txn_type === 'transfer' ? 'From → to' : 'Account or card'" icon="icon-wallet" tone="primary">{{ $labels['from'] }}{{ $labels['to'] ? ' → '.$labels['to'] : '' }}</x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Category" icon="icon-tag" tone="primary">{{ $labels['category'] ?? '—' }}<x-slot:foot>{{ $labels['contact'] ?? '' }}</x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-section title="Occurrences">
                @if ($occurrences->isEmpty())
                    <p class="text-muted mb-0">The first one appears {{ \App\Services\Obligations\Clock::reminderTiming((string) $r->user_id)['lead'] }} days before its date.</p>
                @else
                    <div class="table-responsive">
                        <table class="table pmm-table pmm-table-plain mb-0">
                            <thead><tr><th scope="col">Due</th><th scope="col">Status</th><th scope="col">Transaction</th><th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($occurrences as $o)
                                    @php $t = $transactions[$o->id] ?? null; @endphp
                                    <tr>
                                        <td class="text-nowrap">{{ \App\View\Display::calendarDate($o->due_date->format('Y-m-d')) }}</td>
                                        <td><x-status-badge :status="$o->status" :label="\App\Services\Obligations\RecurringManager::OCCURRENCE_STATUSES[$o->status] ?? $o->status" /></td>
                                        <td>
                                            @if ($t)
                                                <a class="ref" href="{{ route('workspace.transactions.show', $t->reference) }}">{{ $t->reference }}</a> {{ \App\Support\Money::format((string) $t->amount) }}
                                                @if ($t->deleted_at)<span class="fs-xs text-muted">(in the Recycle Bin)</span>@endif
                                            @elseif ($o->status === 'pending_confirmation')
                                                <span class="text-muted fs-sm">Nothing recorded yet</span>
                                            @endif
                                        </td>
                                        <td class="col-actions text-nowrap">
                                            @if ($canEdit && $o->status === 'pending_confirmation')
                                                <x-button :href="route('workspace.recurring.confirm-form', [$r->reference, $o->id])" size="sm" icon="icon-check">Confirm</x-button>
                                                <form method="POST" action="{{ route('workspace.recurring.skip', [$r->reference, $o->id]) }}" class="d-inline">@csrf<x-button type="submit" size="sm" variant="plain">Skip</x-button></form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-section>
        </div>
        <div class="col-lg-4">
            <x-section title="Coming up" subtitle="A forecast; nothing is counted until you confirm.">
                @forelse ($next as $date)
                    <div class="d-flex justify-content-between py-1"><span>{{ \App\View\Display::calendarDate($date) }}</span><span>{{ \App\Support\Money::format((string) $r->amount) }}</span></div>
                @empty
                    <p class="text-muted mb-0">{{ $r->status === 'active' ? 'No more dates.' : 'Not scheduled while '.$r->status.'.' }}</p>
                @endforelse
            </x-section>
        </div>
    </div>

    <x-slot:drawers>
        @can('recurring.delete')
            <x-confirm-modal id="delete-rule" :title="'Delete '.$r->name.'?'" :action="route('workspace.recurring.destroy', $r->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">It goes to the Recycle Bin with its occurrences. Transactions you already confirmed stay in Transactions.</x-confirm-modal>
        @endcan
        @if ($canEdit && $r->status !== 'ended')
            <x-confirm-modal id="end-rule" :title="'End '.$r->name.'?'" :action="route('workspace.recurring.status', [$r->reference, 'end'])" method="POST" confirm-label="End">No new occurrences will be created. Ones already waiting can still be confirmed or skipped; confirmed transactions stay.</x-confirm-modal>
        @endif
    </x-slot:drawers>
</x-layouts.app>
