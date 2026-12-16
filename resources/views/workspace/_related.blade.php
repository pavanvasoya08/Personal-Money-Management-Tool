{{--
    "Notes and files" on a record's page (Phase 13): the notes linked to it and the files attached to it.
    $type: the record type (RecordTargets), $record: the model. Shown only with notes.view or documents.view.
--}}
@php
    $related = \App\View\RelatedRecords::for(auth()->user(), $type, $record);
    $canNotes = auth()->user()->can('notes.view') && in_array($type, \App\Services\Records\RecordTargets::NOTE_LINKS, true);
    $canFiles = auth()->user()->can('documents.view');
@endphp
@if ($canNotes || $canFiles)
    <x-section title="Notes and files" class="mt-3">
        @if ($canNotes)
            <h3 class="pmm-subheading">Notes</h3>
            @if ($related['notes']->isEmpty())
                <p class="text-muted">No notes linked.</p>
            @else
                <ul class="list-unstyled mb-2">
                    @foreach ($related['notes'] as $n)
                        <li class="py-1">@if ($n->is_pinned)<i class="icon-pin text-primary" aria-hidden="true"></i> @endif<a href="{{ route('workspace.notes.show', $n->reference) }}">{{ $n->title }}</a> <span class="ref">{{ $n->reference }}</span></li>
                    @endforeach
                </ul>
            @endif
            @can('notes.create')
                <x-button :href="route('workspace.notes.create', ['link' => $type.':'.$record->reference])" variant="default" size="sm" icon="icon-plus" class="mb-3">Add note</x-button>
            @endcan
        @endif
        @if ($canFiles)
            <h3 class="pmm-subheading">Files</h3>
            @include('workspace.documents._list', ['files' => $related['files'], 'attachTo' => $type.':'.$record->reference])
        @endif
    </x-section>
@endif
