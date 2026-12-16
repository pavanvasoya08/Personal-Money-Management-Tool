{{-- One file: details, what it is attached to, an inline preview for images, download. --}}
@php $types = \App\Services\Documents\DocumentManager::DOCUMENT_TYPES; @endphp
<x-layouts.app :title="$file->title">
    <x-page-header :title="$file->title" :breadcrumbs="[['label' => 'Documents', 'href' => route('workspace.documents.index')], ['label' => $file->reference]]" :subtitle="$file->original_filename">
        <x-slot:actions>
            <x-button :href="route('workspace.documents.download', $file->reference)" icon="icon-download">Download</x-button>
            @can('documents.edit')<x-button :href="route('workspace.documents.edit', $file->reference)" variant="default" icon="icon-pencil">Edit details</x-button>@endcan
            @can('documents.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-file">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>
    <div class="row g-3">
        <div class="col-lg-8">
            <x-section title="Preview">
                @if (str_starts_with($file->mime_type, 'image/'))
                    <img src="{{ route('workspace.documents.preview', $file->reference) }}" alt="{{ $file->title }}" class="pmm-doc-preview">
                @else
                    <x-state kind="empty" icon="icon-file-text" title="PDF document">Download the file to open it.</x-state>
                @endif
            </x-section>
        </div>
        <div class="col-lg-4">
            <x-section title="Details">
                <dl class="pmm-kv mb-0">
                    <dt>Reference</dt><dd class="ref">{{ $file->reference }}</dd>
                    <dt>Type</dt><dd>{{ $file->document_type ? $types[$file->document_type] : 'Not set' }}</dd>
                    <dt>Document date</dt><dd>{{ $file->document_date ? \App\View\Display::calendarDate($file->document_date->format('Y-m-d')) : 'Not set' }}</dd>
                    <dt>Attached to</dt><dd>
                        @if ($target)
                            @if ($target['url'])<a href="{{ $target['url'] }}">{{ $target['name'] }}</a>@else{{ $target['name'] }}@endif
                            <div class="fs-sm text-muted">{{ $target['label'] }} · {{ $target['reference'] }}@if ($target['deleted']) · in the Recycle Bin @endif</div>
                        @else
                            Standalone document
                        @endif
                    </dd>
                    <dt>In Financial Documents</dt><dd>{{ $file->is_financial_document ? 'Yes' : 'No' }}</dd>
                    <dt>File</dt><dd>{{ strtoupper(\App\Services\Documents\DocumentManager::MIME_TYPES[$file->mime_type] ?? 'file') }} · {{ \App\View\Display::fileSize($file->size_bytes) }}</dd>
                    <dt>Uploaded</dt><dd>{{ \App\View\Display::dateTime($file->created_at) }}</dd>
                    <dt>SHA-256</dt><dd class="font-monospace fs-sm">{{ substr($file->sha256, 0, 16) }}…</dd>
                </dl>
            </x-section>
        </div>
    </div>
    @can('documents.delete')
        @push('modals')
            <x-confirm-modal id="delete-file" :title="'Delete '.$file->title.'?'" :action="route('workspace.documents.destroy', $file->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">The file is kept until you delete it permanently from the Recycle Bin.</x-confirm-modal>
        @endpush
    @endcan
</x-layouts.app>
