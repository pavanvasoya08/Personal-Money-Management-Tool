{{-- Financial Documents library (ATT): standalone documents and files marked for the library; "All files" adds every attachment. --}}
@php $types = \App\Services\Documents\DocumentManager::DOCUMENT_TYPES; @endphp
<x-layouts.app title="Documents">
    <x-page-header title="Documents" subtitle="Receipts, invoices, statements and agreements. Files are private and only you can download them.">
        @can('documents.create')
            <x-slot:actions><x-button :href="route('workspace.documents.create')" icon="icon-upload">Upload document</x-button></x-slot:actions>
        @endcan
    </x-page-header>
    @include('workspace._bin-note')

    <x-table label="Documents" :empty="$files->isEmpty()">
        <x-slot:tabs>
            <ul class="nav nav-pills pmm-bin-switch" aria-label="Show">
                <li class="nav-item"><a @class(['nav-link', 'active' => ! $bin && ! $all]) href="{{ route('workspace.documents.index') }}">Financial Documents</a></li>
                <li class="nav-item"><a @class(['nav-link', 'active' => ! $bin && $all]) href="{{ route('workspace.documents.index', ['show' => 'all']) }}">All files</a></li>
                @can('documents.restore')
                    <li class="nav-item"><a @class(['nav-link', 'active' => $bin]) href="{{ route('workspace.documents.index', ['view' => 'deleted']) }}"><i class="icon-trash-2 me-1" aria-hidden="true"></i>Recycle Bin</a></li>
                @endcan
            </ul>
        </x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search title, file name or reference…" :keep="['per_page', 'view', 'show']">
                <select name="type" class="form-select w-auto" aria-label="Document type" data-auto-submit>
                    <option value="">Type: All</option>
                    @foreach ($types as $value => $label)<option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>@endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Document</th><th scope="col">Type</th><th scope="col">Attached to</th><th scope="col">Date</th><th scope="col">Size</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($files as $f)
            @php $t = $f->attachable_type ? ($targets[$f->attachable_type.':'.$f->attachable_id] ?? null) : null; @endphp
            <tr>
                <td data-label="Document">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <i class="{{ $f->mime_type === 'application/pdf' ? 'icon-file-text' : 'icon-image' }} text-muted" aria-hidden="true"></i>
                        <div class="min-w-0">
                            @if ($bin)<span class="pmm-cell-title">{{ $f->title }}</span>@else<a class="pmm-cell-title" href="{{ route('workspace.documents.show', $f->reference) }}">{{ $f->title }}</a>@endif
                            <div class="pmm-cell-sub text-truncate">{{ $f->original_filename }} · <span class="ref">{{ $f->reference }}</span></div>
                        </div>
                    </div>
                </td>
                <td data-label="Type">{{ $f->document_type ? $types[$f->document_type] : '—' }}</td>
                <td data-label="Attached to">
                    @if ($t)
                        @if ($t['url'])<a href="{{ $t['url'] }}">{{ $t['name'] }}</a>@else{{ $t['name'] }}@endif
                        <div class="pmm-cell-sub">{{ $t['label'] }} · {{ $t['reference'] }}</div>
                    @else
                        <span class="text-muted">Standalone</span>
                    @endif
                </td>
                <td data-label="Date" class="text-nowrap">{{ $f->document_date ? \App\View\Display::calendarDate($f->document_date->format('Y-m-d')) : \App\View\Display::date($f->created_at) }}</td>
                <td data-label="Size" class="text-nowrap">{{ \App\View\Display::fileSize($f->size_bytes) }}</td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'documents', 'key' => $f->reference, 'name' => $f->title,
                            'restore' => route('workspace.documents.restore', $f->reference), 'force' => route('workspace.documents.force-delete', $f->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$f->title">
                            <x-dropdown-item :href="route('workspace.documents.download', $f->reference)" icon="icon-download">Download</x-dropdown-item>
                            @can('documents.edit')<x-dropdown-item :href="route('workspace.documents.edit', $f->reference)" icon="icon-pencil">Edit details</x-dropdown-item>@endcan
                            @can('documents.delete')
                                <x-dropdown-item divider />
                                <x-dropdown-item :modal="'delete-'.$f->reference" icon="icon-trash-2" danger>Delete</x-dropdown-item>
                            @endcan
                        </x-dropdown-actions>
                        @can('documents.delete')
                            @push('modals')
                                <x-confirm-modal :id="'delete-'.$f->reference" :title="'Delete '.$f->title.'?'" :action="route('workspace.documents.destroy', $f->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">The file is kept until you delete it permanently from the Recycle Bin.</x-confirm-modal>
                            @endpush
                        @endcan
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'type']))
                <x-state kind="no-results">No documents match your search.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted files appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-paperclip" title="No documents yet">Upload receipts, statements and agreements, or attach files from a transaction, loan or other record.
                    @can('documents.create')<x-slot:action><x-button :href="route('workspace.documents.create')" icon="icon-upload">Upload document</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$files" /></x-slot:footer>
    </x-table>
</x-layouts.app>
