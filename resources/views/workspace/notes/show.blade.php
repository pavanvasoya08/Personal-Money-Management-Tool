{{-- One note: its text (stored cleaned, so printed as HTML), category, tags, links to records and attached files. --}}
@php $canEdit = auth()->user()->can('update', $note); @endphp
<x-layouts.app :title="$note->title">
    <x-page-header :title="$note->title" :breadcrumbs="[['label' => 'Notes', 'href' => route('workspace.notes.index')], ['label' => $note->reference]]"
        :subtitle="'Updated '.\App\View\Display::dateTime($note->updated_at).' · created '.\App\View\Display::dateTime($note->created_at)">
        <x-slot:actions>
            @if ($canEdit)
                <form method="POST" action="{{ route('workspace.notes.pin', $note->reference) }}">@csrf<x-button type="submit" variant="default" :icon="$note->is_pinned ? 'icon-pin-off' : 'icon-pin'">{{ $note->is_pinned ? 'Unpin' : 'Pin' }}</x-button></form>
                <x-button :href="route('workspace.notes.edit', $note->reference)" variant="default" icon="icon-pencil">Edit</x-button>
            @endif
            @can('notes.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-note">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-section>
                @if ($note->body_html !== '')
                    <div class="pmm-rich-text">{!! $note->body_html !!}</div>
                @else
                    <p class="text-muted mb-0">This note has no text yet.</p>
                @endif
            </x-section>
        </div>
        <div class="col-lg-4">
            <x-section title="Details">
                <dl class="pmm-kv mb-0">
                    <dt>Reference</dt><dd><span class="ref">{{ $note->reference }}</span></dd>
                    <dt>Category</dt><dd>{{ $note->noteCategory?->name ?? 'None' }}</dd>
                    <dt>Tags</dt><dd>@forelse ($tags as $name)<x-badge tone="neutral">{{ $name }}</x-badge> @empty None @endforelse</dd>
                    <dt>Pinned</dt><dd>{{ $note->is_pinned ? 'Yes' : 'No' }}</dd>
                </dl>
            </x-section>

            <x-section title="Linked records" class="mt-3">
                @if ($links->isEmpty())
                    <p class="text-muted">Not linked to any record.</p>
                @else
                    <ul class="list-unstyled mb-3">
                        @foreach ($links as $link)
                            @php $t = $targets[$link->linkable_type.':'.$link->linkable_id] ?? null; @endphp
                            <li class="d-flex align-items-center justify-content-between gap-2 py-1">
                                <div class="min-w-0">
                                    <div class="fs-sm text-muted">{{ \App\Services\Records\RecordTargets::TYPES[$link->linkable_type][1] ?? 'Record' }}</div>
                                    @if ($t && $t['url'])<a href="{{ $t['url'] }}">{{ $t['name'] }}</a>@else<span>{{ $t['name'] ?? 'No longer available' }}</span>@endif
                                    @if ($t)<span class="ref">{{ $t['reference'] }}</span>@endif
                                    @if ($t && $t['deleted'])<x-badge tone="neutral">In the Recycle Bin</x-badge>@endif
                                </div>
                                @if ($canEdit)
                                    <form method="POST" action="{{ route('workspace.notes.links.destroy', [$note->reference, $link->id]) }}">@csrf @method('DELETE')
                                        <button type="submit" class="btn btn-default btn-sm" aria-label="Remove link"><i class="icon-unlink" aria-hidden="true"></i></button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($canEdit)
                    <form method="POST" action="{{ route('workspace.notes.links.store', $note->reference) }}" novalidate>
                        @csrf
                        <div class="row g-2">
                            <x-form.select name="link_type" label="Link to" :options="collect(\App\Services\Records\RecordTargets::NOTE_LINKS)->mapWithKeys(fn ($t) => [$t => \App\Services\Records\RecordTargets::TYPES[$t][1]])->all()" :placeholder="null" col="col-sm-6" />
                            <x-form.input name="link_reference" label="Reference" placeholder="TXN-000012" maxlength="20" col="col-sm-6" />
                        </div>
                        <x-form.error name="link" />
                        <x-button type="submit" variant="default" icon="icon-link" class="mt-2">Add link</x-button>
                    </form>
                @endif
            </x-section>

            @can('documents.view')
                <x-section title="Attached files" class="mt-3">
                    @include('workspace.documents._list', ['files' => $attachments, 'attachTo' => 'note:'.$note->reference])
                </x-section>
            @endcan
        </div>
    </div>

    @can('notes.delete')
        @push('modals')
            <x-confirm-modal id="delete-note" :title="'Delete '.$note->title.'?'" :action="route('workspace.notes.destroy', $note->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">You can restore it from the Recycle Bin. Its links and attached files stay with it.</x-confirm-modal>
        @endpush
    @endcan
</x-layouts.app>
