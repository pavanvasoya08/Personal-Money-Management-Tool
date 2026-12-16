{{-- All-users login history (A1-14, I-5): event, user and timestamp only. Never an IP, device or attempted email. --}}
<x-layouts.app title="Login history" workspace="admin">
    <x-table label="Login history" :page="true" title="Login history" subtitle="Sign-ins, sign-outs, failed attempts and lockouts for the accounts you can see. Kept for 2 years." :empty="$rows->isEmpty()">
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search by account name, reference or event…">
                <select name="event" class="form-select w-auto" aria-label="Event" data-auto-submit>
                    <option value="">Event: All</option>
                    @foreach ($events as $key => [$label])<option value="{{ $key }}" @selected(request('event') === $key)>{{ $label }}</option>@endforeach
                </select>
                <x-table.date-range />
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head><th scope="col">Account</th><th scope="col">Event</th><th scope="col">When</th></x-slot:head>
        @foreach ($rows as $row)
            @php $bad = in_array($row->event, ['login_failed', 'password_failed', 'two_factor_failed', 'locked'], true); @endphp
            <tr>
                <td data-label="Account">{{ $row->user_full_name ?? 'Unknown account' }} @if ($row->user_reference)<div class="pmm-cell-sub ref">{{ $row->user_reference }}</div>@endif</td>
                <td data-label="Event"><span @class(['text-expense fw-semibold' => $bad])>{{ $events[$row->event][0] ?? \App\View\Display::event($row->event) }}</span></td>
                <td data-label="When">{{ \App\View\Display::dateTime($row->created_at) }}</td>
            </tr>
        @endforeach
        <x-slot:emptyState><x-state :kind="request()->hasAny(['q', 'event']) ? 'no-results' : 'empty'" icon="icon-log-in">{{ request()->hasAny(['q', 'event']) ? 'No events match your search.' : 'Sign-in events appear here.' }}</x-state></x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rows" /></x-slot:footer>
    </x-table>
</x-layouts.app>
