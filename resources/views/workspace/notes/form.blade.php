{{-- Add or edit a note: title, rich text (Quill; cleaned on the server), category, tags, pin, and a first link when opened from a record. --}}
@php $editing = $note !== null; $title = $editing ? 'Edit note' : 'Add note'; @endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Notes', 'href' => route('workspace.notes.index')], ['label' => $editing ? $note->reference : 'New']]" />
    <form method="POST" action="{{ $editing ? route('workspace.notes.update', $note->reference) : route('workspace.notes.store') }}" novalidate data-warn-unsaved>
        @csrf
        @if ($editing) @method('PUT') @endif
        @if ($link)<input type="hidden" name="link" value="{{ $link }}">@endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Note">
                    <x-form.input name="title" label="Title" :value="$note?->title" :required="true" maxlength="200" />
                    <x-form.field name="body" id="note-body" label="Text" :error-key="'body'">
                        <textarea id="note-body" name="body" rows="10" @class(['form-control', 'is-invalid' => $errors->has('body')]) data-rich-editor aria-label="Note text" placeholder="Write your note…">{{ old('body', $note?->body_html) }}</textarea>
                    </x-form.field>
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="Organise">
                    <x-form.select name="note_category_id" label="Category" :options="$categories" :value="$note?->note_category_id" placeholder="No category" />
                    <x-form.input name="new_category" label="Or a new category" maxlength="100" placeholder="For example Tax" help="Creates the category and puts the note in it." />
                    <x-form.input name="tags" label="Tags" :value="$tags" maxlength="700" placeholder="tax, insurance" help="Separate tags with commas. Up to 10." />
                    <x-form.check type="switch" name="is_pinned" label="Pin to the top of the list" :checked="(bool) old('is_pinned', $note?->is_pinned)" />
                    @if ($link)<p class="fs-sm text-muted mb-0"><i class="icon-link" aria-hidden="true"></i> The note will be linked to {{ \Illuminate\Support\Str::after($link, ':') }}.</p>@endif
                </x-section>
            </div>
        </div>
        <x-form.actions>
            <x-button :href="$editing ? route('workspace.notes.show', $note->reference) : route('workspace.notes.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save changes' : 'Add note' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
