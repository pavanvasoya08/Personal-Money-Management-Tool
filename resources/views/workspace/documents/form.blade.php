{{-- Upload a document (optionally attached to a record) or edit its details. The file itself is never replaced. --}}
@php $editing = $file !== null; $title = $editing ? 'Edit '.$file->title : 'Upload document'; @endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Documents', 'href' => route('workspace.documents.index')], ['label' => $editing ? $file->reference : 'New']]" />
    <form method="POST" action="{{ $editing ? route('workspace.documents.update', $file->reference) : route('workspace.documents.store') }}" enctype="multipart/form-data" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        @if ($attachTo)<input type="hidden" name="attach_to" value="{{ $attachTo }}">@endif
        <x-section title="Document" class="mb-3">
            @unless ($editing)
                <x-form.field name="file" id="document-file" label="File" :required="true" :error-key="'file'" :help="'PDF, JPEG, PNG or WebP, up to '.\App\View\Display::fileSize($maxKb * 1024).'.'">
                    <input type="file" id="document-file" name="file" accept="application/pdf,image/jpeg,image/png,image/webp" @class(['form-control', 'is-invalid' => $errors->has('file')]) required>
                </x-form.field>
                @if ($target)<p class="fs-sm text-muted"><i class="icon-paperclip" aria-hidden="true"></i> It will be attached to {{ $target->getAttribute('reference') }}.</p>@endif
            @endunless
            <div class="row g-3">
                <x-form.input name="title" label="Title" :value="$file?->title" maxlength="200" col="col-md-6" help="Leave empty to use the file name." />
                <x-form.select name="document_type" label="Type" :options="\App\Services\Documents\DocumentManager::DOCUMENT_TYPES" :value="$file?->document_type" placeholder="Not set" col="col-md-3" />
                <x-form.input type="date" name="document_date" label="Document date" :value="$file?->document_date?->format('Y-m-d')" col="col-md-3" />
            </div>
            @if (($editing && $file->attachable_type !== null) || (! $editing && $target))
                <x-form.check type="switch" name="is_financial_document" label="Also show it in Financial Documents" :checked="(bool) old('is_financial_document', $file?->is_financial_document)" />
            @endif
        </x-section>
        <x-form.actions>
            <x-button :href="$editing ? route('workspace.documents.show', $file->reference) : route('workspace.documents.index')" variant="default">Cancel</x-button>
            <x-button type="submit" :icon="$editing ? 'icon-check' : 'icon-upload'">{{ $editing ? 'Save details' : 'Upload' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
