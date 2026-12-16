{{--
    The signed-in user's own exports from the last 7 days (R-8). Files are prepared in the background and can be
    downloaded for 24 hours; then they are deleted automatically.
--}}
@use('App\Services\Exports\ReportDocuments')
@use('App\Services\Exports\Exporter')
<x-layouts.app title="My exports">
    <x-page-header title="My exports" subtitle="CSV, Excel and PDF files of your reports. Each file can be downloaded for 24 hours, then it is deleted." />

    <x-table label="My exports" :empty="$exports->isEmpty()" :compact="true">
        <x-slot:head>
            <th scope="col">Report</th><th scope="col">Format</th><th scope="col">Requested</th><th scope="col">Status</th><th scope="col">Available until</th><th scope="col" class="col-actions"><span class="visually-hidden">Download</span></th>
        </x-slot:head>
        @foreach ($exports as $export)
            @php $available = Exporter::downloadable(auth()->user(), $export); @endphp
            <tr>
                <td data-label="Report"><span class="pmm-cell-title">{{ ReportDocuments::TYPES[$export->report_type][1] ?? $export->report_type }}</span></td>
                <td data-label="Format">{{ ReportDocuments::FORMATS[$export->format] ?? $export->format }}</td>
                <td data-label="Requested" class="text-nowrap">{{ \App\View\Display::dateTime($export->created_at) }}</td>
                <td data-label="Status">
                    @php $status = $export->status === 'ready' && ! $available ? 'expired' : $export->status; @endphp
                    <x-status-badge :status="$status" :tone="['queued' => 'info', 'ready' => 'success', 'failed' => 'danger', 'expired' => 'neutral'][$status] ?? 'neutral'"
                        :label="['queued' => 'Being prepared', 'ready' => 'Ready', 'failed' => 'Failed', 'expired' => 'Expired'][$status] ?? ucfirst($status)" />
                </td>
                <td data-label="Available until" class="text-nowrap">{{ $available ? \App\View\Display::dateTime($export->expires_at) : '—' }}</td>
                <td class="col-actions">
                    @if ($available)
                        <x-button :href="route('workspace.exports.download', $export->id)" variant="default" size="sm" icon="icon-download">Download</x-button>
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            <x-state kind="empty" icon="icon-download" title="No exports yet">Use Export on Smart reports, Expense analytics, Month-to-month or Annual review. The file is prepared in the background and appears here.</x-state>
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$exports" /></x-slot:footer>
    </x-table>

    @if ($exports->getCollection()->contains(fn ($e) => $e->status === 'queued'))
        <x-alert tone="secondary" icon="icon-info" class="mt-3">Files are prepared by the background worker (<code>php artisan queue:work</code>). Reload this page in a moment; you also get a notification when a file is ready.</x-alert>
    @endif
</x-layouts.app>
