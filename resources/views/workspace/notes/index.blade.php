{{-- Personal Finance Notes (NTE): pinned first, then the most recently changed; search, category, tag and pin filters. --}}
<x-layouts.app title="Notes">
    <x-page-header title="Notes" subtitle="Private notes about your money. Only you can see them.">
        <x-slot:actions>
            <x-button :href="route('workspace.notes.categories.index')" variant="default" icon="icon-folder">Categories</x-button>
            @can('notes.create')<x-button :href="route('workspace.notes.create')" icon="icon-plus">Add note</x-button>@endcan
        </x-slot:actions>
    </x-page-header>
    @include('workspace._bin-note')

    <x-table label="Notes" :empty="$notes->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.notes.index', 'label' => 'All notes', 'module' => 'notes'])</x-slot:tabs>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search title, text or reference…" :keep="['per_page', 'view']">
                @if ($categories->isNotEmpty())
                    <select name="category" class="form-select w-auto" aria-label="Category" data-auto-submit>
                        <option value="">Category: All</option>
                        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') === $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                @endif
                @if ($allTags->isNotEmpty())
                    <select name="tag" class="form-select w-auto" aria-label="Tag" data-auto-submit>
                        <option value="">Tag: All</option>
                        @foreach ($allTags as $t)<option value="{{ $t->id }}" @selected(request('tag') === $t->id)>{{ $t->name }}</option>@endforeach
                    </select>
                @endif
                <select name="pinned" class="form-select w-auto" aria-label="Pinned" data-auto-submit>
                    <option value="">All notes</option>
                    <option value="1" @selected(request('pinned') === '1')>Pinned only</option>
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Note</th><th scope="col">Category and tags</th><th scope="col">Links</th><th scope="col">Updated</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($notes as $note)
            <tr>
                <td data-label="Note">
                    <div class="d-flex align-items-start gap-2">
                        @if ($note->is_pinned)<i class="icon-pin text-primary mt-1" aria-hidden="true"></i><span class="visually-hidden">Pinned.</span>@endif
                        <div class="min-w-0">
                            @if ($bin)<span class="pmm-cell-title">{{ $note->title }}</span>@else<a class="pmm-cell-title" href="{{ route('workspace.notes.show', $note->reference) }}">{{ $note->title }}</a>@endif
                            <div class="pmm-cell-sub text-truncate pmm-note-preview">{{ \Illuminate\Support\Str::limit($note->body_text, 140) ?: 'No text' }}</div>
                            <span class="ref">{{ $note->reference }}</span>
                        </div>
                    </div>
                </td>
                <td data-label="Category and tags">
                    @if ($note->noteCategory)<div>{{ $note->noteCategory->name }}</div>@endif
                    @foreach ($tags[$note->id] ?? [] as $name)<x-badge tone="neutral">{{ $name }}</x-badge> @endforeach
                    @if (! $note->noteCategory && empty($tags[$note->id]))<span class="text-muted">—</span>@endif
                </td>
                <td data-label="Links">{{ (int) ($links[$note->id] ?? 0) }}</td>
                <td data-label="Updated" class="text-nowrap">{{ \App\View\Display::dateTime($note->updated_at) }}</td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'notes', 'key' => $note->reference, 'name' => $note->title,
                            'restore' => route('workspace.notes.restore', $note->reference), 'force' => route('workspace.notes.force-delete', $note->reference)])
                    @else
                        <x-dropdown-actions :label="'Actions for '.$note->title">
                            <x-dropdown-item :href="route('workspace.notes.show', $note->reference)" icon="icon-eye">Open</x-dropdown-item>
                            @can('notes.edit')
                                <x-dropdown-item :href="route('workspace.notes.edit', $note->reference)" icon="icon-pencil">Edit</x-dropdown-item>
                                <x-dropdown-item :action="route('workspace.notes.pin', $note->reference)" :icon="$note->is_pinned ? 'icon-pin-off' : 'icon-pin'">{{ $note->is_pinned ? 'Unpin' : 'Pin to top' }}</x-dropdown-item>
                            @endcan
                            @can('notes.delete')
                                <x-dropdown-item divider />
                                <x-dropdown-item :modal="'delete-'.$note->reference" icon="icon-trash-2" danger>Delete</x-dropdown-item>
                            @endcan
                        </x-dropdown-actions>
                        @can('notes.delete')
                            @push('modals')
                                <x-confirm-modal :id="'delete-'.$note->reference" :title="'Delete '.$note->title.'?'" :action="route('workspace.notes.destroy', $note->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">You can restore it from the Recycle Bin.</x-confirm-modal>
                            @endpush
                        @endcan
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'category', 'tag', 'pinned']))
                <x-state kind="no-results">No notes match your search.</x-state>
            @elseif ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted notes appear here.</x-state>
            @else
                <x-state kind="empty" icon="icon-notebook-text" title="No notes yet">Keep notes about plans, agreements, tax or anything else, and link them to your records.
                    @can('notes.create')<x-slot:action><x-button :href="route('workspace.notes.create')" icon="icon-plus">Add note</x-button></x-slot:action>
                    @endcan
                </x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$notes" /></x-slot:footer>
    </x-table>
</x-layouts.app>
