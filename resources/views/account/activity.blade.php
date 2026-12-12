{{-- My Activity Log: the user's own meaningful actions (MRD Part 24). Only the owner sees descriptions. --}}
<x-layouts.app title="My activity">
    <x-page-header title="My account" subtitle="Your details and how the app works for you." />
    <x-account.tabs />
    <x-table label="My activity log" title="My activity log" :empty="$rows->isEmpty()">
        <x-slot:head>
            <th scope="col">Reference</th><th scope="col">Activity</th><th scope="col">Area</th><th scope="col">When</th><th scope="col">Result</th>
        </x-slot:head>
        @foreach ($rows as $row)
            <tr>
                <td data-label="Reference"><span class="ref">{{ $row->reference }}</span></td>
                <td data-label="Activity"><span class="pmm-cell-title">{{ $row->description }}</span>@if ($row->record_reference)<div class="pmm-cell-sub ref">{{ $row->record_reference }}</div>@endif</td>
                <td data-label="Area">{{ \Illuminate\Support\Str::headline($row->module) }}</td>
                <td data-label="When">{{ \App\View\Display::dateTime($row->created_at) }}</td>
                <td data-label="Result"><x-status-badge :status="$row->result === 'success' ? 'completed' : 'failed'" :label="ucfirst($row->result)" /></td>
            </tr>
        @endforeach
        <x-slot:emptyState><x-state kind="empty" icon="icon-activity" title="No activity yet">Changes you make to your account appear here.</x-state></x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rows" /></x-slot:footer>
    </x-table>
</x-layouts.app>
