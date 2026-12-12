{{-- Audit logs: administrative and security changes, non-financial metadata only. Read-only; nobody can edit or delete them. --}}
<x-layouts.app title="Audit logs" workspace="admin">
    <x-page-header title="Audit logs" subtitle="Security-relevant and administrative changes. Field names and permission keys only — never values. Kept for 8 years." />
    <x-table label="Audit logs" :empty="$rows->isEmpty()">
        <x-slot:toolbar><x-table.toolbar placeholder="Search by event, reference or account…" /></x-slot:toolbar>
        <x-slot:head><th scope="col">Reference</th><th scope="col">Event</th><th scope="col">By</th><th scope="col">Account</th><th scope="col">Details</th><th scope="col">When</th></x-slot:head>
        @foreach ($rows as $row)
            @php
                $meta = json_decode((string) $row->metadata, true) ?: [];
                $details = collect($meta)->map(fn ($v, $k) => \Illuminate\Support\Str::headline($k).': '.(is_array($v) ? implode(', ', $v) : (is_bool($v) ? ($v ? 'yes' : 'no') : $v)))->implode(' · ');
            @endphp
            <tr>
                <td data-label="Reference"><span class="ref">{{ $row->reference }}</span></td>
                <td data-label="Event"><span class="mono fs-xs">{{ $row->event }}</span></td>
                <td data-label="By">{{ $row->actor_name ?? ($row->actor_type === 'system' ? 'System' : '—') }}</td>
                <td data-label="Account">{{ $row->subject_name ?? '—' }} @if ($row->subject_reference)<div class="pmm-cell-sub ref">{{ $row->subject_reference }}</div>@elseif ($row->record_reference)<div class="pmm-cell-sub ref">{{ $row->record_reference }}</div>@endif</td>
                <td data-label="Details"><span class="fs-xs text-muted">{{ $details ?: '—' }}</span></td>
                <td data-label="When">{{ \App\View\Display::dateTime($row->created_at) }}</td>
            </tr>
        @endforeach
        <x-slot:emptyState><x-state :kind="request()->has('q') ? 'no-results' : 'empty'" icon="icon-clipboard-check">{{ request()->has('q') ? 'No entries match your search.' : 'Audit entries appear here.' }}</x-state></x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rows" /></x-slot:footer>
    </x-table>
</x-layouts.app>
