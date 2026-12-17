{{--
    My Activity Log (MRD Part 24; my_activity.view): the user's own meaningful actions, with area, result and
    date filters, the fields each change touched (values are never stored), and the IP address and device the
    user acted from (owner only, A1-14). Export with my_activity.export (logged).
--}}
<x-layouts.app title="My activity">
    <x-page-header title="My account" subtitle="Your details and how the app works for you." />
    <x-account.tabs />
    <x-table label="My activity log" title="My activity log" subtitle="Only you can see this. Kept for 5 years." :empty="$rows->isEmpty()">
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search activity or reference…" :keep="['per_page']">
                @if ($areas !== [])
                    <select name="area" class="form-select w-auto" aria-label="Area" data-auto-submit>
                        <option value="">Area: All</option>
                        @foreach ($areas as $value => $label)<option value="{{ $value }}" @selected(($filters['area'] ?? '') === $value)>{{ $label }}</option>@endforeach
                    </select>
                @endif
                <select name="result" class="form-select w-auto" aria-label="Result" data-auto-submit>
                    <option value="">Result: All</option>
                    <option value="success" @selected(($filters['result'] ?? '') === 'success')>Success</option>
                    <option value="failed" @selected(($filters['result'] ?? '') === 'failed')>Failed</option>
                </select>
                <x-table.date-range />
            </x-table.toolbar>
            <div class="pmm-table-subbar">@include('workspace.reports._export', ['module' => 'my_activity', 'report' => 'my_activity', 'params' => array_filter(\Illuminate\Support\Arr::only($filters, ['area', 'result', 'from', 'to']))])</div>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Activity</th><th scope="col">Area</th><th scope="col">When</th><th scope="col">From</th><th scope="col">Result</th>
        </x-slot:head>
        @foreach ($rows as $row)
            @php $fields = (array) (json_decode((string) $row->changes, true)['fields'] ?? []); @endphp
            <tr>
                <td data-label="Activity">
                    <span class="pmm-cell-title">{{ $row->description }}</span>
                    <div class="pmm-cell-sub"><span class="ref">{{ $row->reference }}</span>@if ($row->record_reference) · <span class="ref">{{ $row->record_reference }}</span>@endif</div>
                    @if ($fields !== [])<div class="pmm-cell-sub">Changed: {{ collect($fields)->map(fn ($f) => str_replace('_', ' ', (string) $f))->implode(', ') }}</div>@endif
                </td>
                <td data-label="Area">{{ \Illuminate\Support\Str::headline($row->module) }}</td>
                <td data-label="When" class="text-nowrap">{{ \App\View\Display::dateTime($row->created_at) }}</td>
                <td data-label="From" class="fs-sm">@if ($row->ip_address){{ $row->ip_address }}<div class="text-muted">{{ $device($row->user_agent) }}</div>@else<span class="text-muted">—</span>@endif</td>
                <td data-label="Result"><x-status-badge :status="$row->result === 'success' ? 'completed' : 'failed'" :label="ucfirst($row->result)" /></td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (array_filter($filters))
                <x-state kind="no-results">No activity matches these filters.</x-state>
            @else
                <x-state kind="empty" icon="icon-activity" title="No activity yet">Changes you make to your account appear here.</x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rows" /></x-slot:footer>
    </x-table>
</x-layouts.app>
