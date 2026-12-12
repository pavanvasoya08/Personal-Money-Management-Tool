{{-- The user's own sign-in history, including their own IP and device details (A1-14). Kept 2 years. --}}
<x-layouts.app title="Login history">
    <x-page-header title="My account" subtitle="Your details and how the app works for you." />
    <x-account.tabs />
    <x-table label="Login history" :empty="$rows->isEmpty()">
        <x-slot:toolbar>
            <x-table.toolbar :search="false">
                <select name="result" class="form-select w-auto" aria-label="Result" data-auto-submit>
                    <option value="">Result: All</option>
                    <option value="success" @selected($filter === 'success')>Successful</option>
                    <option value="failed" @selected($filter === 'failed')>Failed</option>
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Event</th><th scope="col">When</th><th scope="col">Device</th><th scope="col">IP address</th><th scope="col">Result</th>
        </x-slot:head>
        @foreach ($rows as $row)
            @php [$label, $result] = $events[$row->event] ?? [\App\View\Display::event($row->event), 'success']; @endphp
            <tr>
                <td data-label="Event"><span class="fw-medium text-body">{{ $label }}</span></td>
                <td data-label="When">{{ \App\View\Display::dateTime($row->created_at) }}</td>
                <td data-label="Device">{{ $device($row->user_agent) ?: '—' }}</td>
                <td data-label="IP address"><span class="mono">{{ $row->ip_address ?? '—' }}</span></td>
                <td data-label="Result"><x-status-badge :status="$result === 'success' ? 'completed' : 'failed'" :label="$result === 'success' ? 'Success' : 'Failed'" /></td>
            </tr>
        @endforeach
        <x-slot:emptyState><x-state kind="empty" icon="bi-box-arrow-in-right" title="No sign-in events">Your sign-ins and sign-outs appear here.</x-state></x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rows" /></x-slot:footer>
    </x-table>
</x-layouts.app>
