{{--
    Reminders (REM): payment reminders made for EMI installments, subscriptions, lending and borrowing, credit card
    bills and recurring transactions, plus the user's own. Tabs: On / Done / Stopped; Recycle Bin for custom ones.
--}}
@use('App\Services\Reminders\ReminderEngine')
@php $kinds = ReminderEngine::KINDS; @endphp
<x-layouts.app title="Reminders">
    <x-page-header title="Reminders" :subtitle="'Usually '.$timing['lead'].' '.($timing['lead'] === 1 ? 'day' : 'days').' before the due date, on the day, then every '.$timing['repeat'].' '.($timing['repeat'] === 1 ? 'day' : 'days').' while overdue. Change this in Preferences.'">
        @can('reminders.create')
            <x-slot:actions><x-button :href="route('workspace.reminders.create')" icon="icon-plus">Add reminder</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    <x-table label="Reminders" :empty="$reminders->isEmpty()">
        <x-slot:tabs>
            <ul class="nav nav-pills pmm-bin-switch" aria-label="Show">
                @foreach (\App\Http\Controllers\Workspace\RemindersController::TABS as $value => $label)
                    <li class="nav-item"><a @class(['nav-link', 'active' => ! $bin && $tab === $value]) href="{{ route('workspace.reminders.index', $value === 'active' ? [] : ['tab' => $value]) }}">{{ $label }}</a></li>
                @endforeach
                @can('reminders.restore')
                    <li class="nav-item"><a @class(['nav-link', 'active' => $bin]) href="{{ route('workspace.reminders.index', ['view' => 'deleted']) }}"><i class="icon-trash-2 me-1" aria-hidden="true"></i>Recycle Bin</a></li>
                @endcan
            </ul>
        </x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search reminders or reference…" :keep="['per_page', 'view', 'tab']">
                <select name="kind" class="form-select w-auto" aria-label="Kind" data-auto-submit>
                    <option value="">Kind: All</option>
                    @foreach ($kinds as $value => $label)<option value="{{ $value }}" @selected(request('kind') === $value)>{{ $label }}</option>@endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Reminder</th><th scope="col">Due</th><th scope="col">Amount</th><th scope="col">Status</th><th scope="col">Timing</th><th scope="col">Last sent</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($reminders as $r)
            @php
                $kind = ReminderEngine::kind($r);
                $active = in_array($r->status, ReminderEngine::ACTIVE, true);
                $lead = $r->lead_days ?? $timing['lead'];
                $repeat = $r->overdue_repeat_days ?? $timing['repeat'];
            @endphp
            <tr>
                <td data-label="Reminder">
                    <span class="pmm-cell-title">{{ $r->title }}</span>
                    <div class="pmm-cell-sub">{{ $kinds[$kind] }} · <span class="ref">{{ $r->reference }}</span></div>
                </td>
                <td data-label="Due" class="text-nowrap">
                    @if ($active)<x-due-indicator :due="$r->due_date->format('Y-m-d')" :today="$today" />@else{{ \App\View\Display::calendarDate($r->due_date->format('Y-m-d')) }}@endif
                </td>
                <td data-label="Amount">@if ($r->amount_due !== null)<x-money :amount="(string) $r->amount_due" />@else<span class="text-muted">{{ $kind === 'card' ? 'As on the statement' : '—' }}</span>@endif</td>
                <td data-label="Status"><x-status-badge :status="$r->status" :label="ReminderEngine::STATUSES[$r->status] ?? $r->status" :tone="$r->status === 'cancelled' ? 'neutral' : null" /></td>
                <td data-label="Timing" class="fs-sm">
                    @if ($kind === 'recurring')
                        On the date
                    @else
                        {{ $lead }}d before, every {{ $repeat }}d overdue
                        @if ($r->lead_days === null && $r->overdue_repeat_days === null)<div class="text-muted">Your usual timing</div>@else<div class="text-muted">Own timing</div>@endif
                    @endif
                </td>
                <td data-label="Last sent" class="text-nowrap fs-sm">{{ isset($lastSent[$r->id]) ? \App\View\Display::dateTime($lastSent[$r->id]) : 'Not yet' }}</td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'reminders', 'key' => $r->reference, 'name' => $r->title,
                            'restore' => route('workspace.reminders.restore', $r->reference), 'force' => route('workspace.reminders.force-delete', $r->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$r->title">
                            @can('reminders.edit')
                                <x-dropdown-item :href="route('workspace.reminders.edit', $r->reference)" icon="icon-pencil">{{ $kind === 'custom' ? 'Edit' : 'Change timing' }}</x-dropdown-item>
                                @if ($active && in_array($kind, ['custom', 'card'], true))<x-dropdown-item :action="route('workspace.reminders.done', $r->reference)" icon="icon-check-check">Mark done</x-dropdown-item>@endif
                                @if ($active)<x-dropdown-item :action="route('workspace.reminders.stop', $r->reference)" icon="icon-bell-off">Stop reminding</x-dropdown-item>@endif
                                @if (! $active)<x-dropdown-item :action="route('workspace.reminders.resume', $r->reference)" icon="icon-bell-ring">Resume</x-dropdown-item>@endif
                            @endcan
                            @if ($kind === 'custom')
                                @can('reminders.delete')
                                    <x-dropdown-item divider />
                                    <x-dropdown-item :modal="'delete-'.$r->reference" icon="icon-trash-2" danger>Delete</x-dropdown-item>
                                @endcan
                            @endif
                        </x-dropdown-actions>
                        @if ($kind === 'custom')
                            @can('reminders.delete')
                                @push('modals')
                                    <x-confirm-modal :id="'delete-'.$r->reference" :title="'Delete '.$r->title.'?'" :action="route('workspace.reminders.destroy', $r->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">No more reminders are sent while it is in the Recycle Bin.</x-confirm-modal>
                                @endpush
                            @endcan
                        @endif
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'kind']))
                <x-state kind="no-results">No reminders match your search.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted reminders appear here.</x-state>
            @elseif ($tab === 'active')
                <x-state kind="empty" icon="icon-bell" title="Nothing to remind you about">Reminders appear here for upcoming EMI installments, renewals, loan due dates, card bills and recurring transactions.
                    @can('reminders.create')<x-slot:action><x-button :href="route('workspace.reminders.create')" icon="icon-plus">Add your own reminder</x-button></x-slot:action>
                    @endcan
                </x-state>
            @else
                <x-state kind="empty" icon="icon-bell" title="None here">Reminders that are {{ $tab === 'completed' ? 'done' : 'stopped' }} appear here.</x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$reminders" /></x-slot:footer>
    </x-table>
</x-layouts.app>
