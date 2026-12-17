{{-- Activity dashboard (A1-14): event, user, timestamp and safe reference only. Financial content is never recorded here. --}}
<x-layouts.app title="Activity logs" workspace="admin">
    <x-table label="Activity logs" :page="true" title="Activity logs" subtitle="What happened and when. Only event names and safe references — never amounts, descriptions, titles, filenames, IP addresses or devices." :empty="$rows->isEmpty()">
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search by account name, reference or event…">
                <select name="event" class="form-select w-auto" aria-label="Event" data-auto-submit>
                    <option value="">Event: All</option>
                    @foreach ($events as $event)<option value="{{ $event }}" @selected(request('event') === $event)>{{ \App\View\Display::event($event) }}</option>@endforeach
                </select>
                <x-table.date-range />
            </x-table.toolbar>
            <div class="pmm-table-subbar">@include('workspace.reports._export', ['module' => 'admin.activity', 'report' => 'admin_activity', 'params' => array_filter(request()->only(['event', 'from', 'to']))])</div>
        </x-slot:toolbar>
        <x-slot:head><th scope="col">Event</th><th scope="col">Account</th><th scope="col">Record</th><th scope="col">When</th></x-slot:head>
        @foreach ($rows as $row)
            <tr>
                <td data-label="Event"><span class="fw-medium text-body">{{ \App\View\Display::event($row->event) }}</span></td>
                <td data-label="Account">{{ $row->user_full_name ?? '—' }} @if ($row->user_reference)<div class="pmm-cell-sub ref">{{ $row->user_reference }}</div>@endif</td>
                <td data-label="Record"><span class="ref">{{ $row->safe_reference ?? '—' }}</span></td>
                <td data-label="When">{{ \App\View\Display::dateTime($row->created_at) }}</td>
            </tr>
        @endforeach
        <x-slot:emptyState><x-state :kind="request()->hasAny(['q', 'event', 'from', 'to']) ? 'no-results' : 'empty'" icon="icon-activity">{{ request()->hasAny(['q', 'event', 'from', 'to']) ? 'No events match your search.' : 'Account and security events appear here.' }}</x-state></x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rows" /></x-slot:footer>
    </x-table>
</x-layouts.app>
