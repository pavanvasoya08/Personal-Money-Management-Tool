{{--
    Files attached to one record, with a small upload form. $files: Attachment collection; $attachTo: "type:REFERENCE".
    Downloads and the upload go through the ownership-checked Documents routes.
--}}
@if ($files->isEmpty())
    <p class="text-muted">No files attached.</p>
@else
    <ul class="list-unstyled mb-3 pmm-file-list">
        @foreach ($files as $f)
            <li class="d-flex align-items-center justify-content-between gap-2 py-1">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <i class="{{ $f->mime_type === 'application/pdf' ? 'icon-file-text' : 'icon-image' }} text-muted" aria-hidden="true"></i>
                    <div class="min-w-0">
                        <a href="{{ route('workspace.documents.show', $f->reference) }}" class="text-truncate d-block">{{ $f->title }}</a>
                        <span class="fs-sm text-muted">{{ \App\View\Display::fileSize($f->size_bytes) }} · <span class="ref">{{ $f->reference }}</span></span>
                    </div>
                </div>
                <x-button :href="route('workspace.documents.download', $f->reference)" variant="default" size="sm" icon="icon-download" :icon-only="true" :label="'Download '.$f->title" />
            </li>
        @endforeach
    </ul>
@endif
@can('documents.create')
    <form method="POST" action="{{ route('workspace.documents.store') }}" enctype="multipart/form-data" novalidate class="pmm-attach-form">
        @csrf
        <input type="hidden" name="attach_to" value="{{ $attachTo }}">
        <input type="hidden" name="return" value="record">
        <label class="form-label" for="attach-{{ \Illuminate\Support\Str::slug($attachTo) }}">Attach a file</label>
        <div class="d-flex gap-2">
            <input type="file" name="file" id="attach-{{ \Illuminate\Support\Str::slug($attachTo) }}" accept="application/pdf,image/jpeg,image/png,image/webp" @class(['form-control', 'is-invalid' => $errors->has('file')]) required>
            <x-button type="submit" variant="default" icon="icon-upload">Upload</x-button>
        </div>
        <x-form.error name="file" />
        <div class="form-text">PDF, JPEG, PNG or WebP, up to {{ \App\View\Display::fileSize(\App\Services\Documents\DocumentManager::maxKilobytes() * 1024) }}.</div>
    </form>
@endcan
