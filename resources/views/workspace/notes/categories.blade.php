{{-- Note categories: add, rename, delete (only while no note uses it), Recycle Bin. --}}
<x-layouts.app title="Note categories">
    <x-page-header title="Note categories" :breadcrumbs="[['label' => 'Notes', 'href' => route('workspace.notes.index')], ['label' => 'Categories']]" subtitle="Group your notes. A category in use cannot be deleted." />
    @include('workspace._bin-note')
    <div class="row g-3">
        <div class="col-lg-8">
            <x-table label="Note categories" :empty="$categories->isEmpty()">
                <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.notes.categories.index', 'label' => 'All categories', 'module' => 'notes'])</x-slot:tabs>
                <x-slot:head>
                    <th scope="col">Name</th><th scope="col">Notes</th><th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
                </x-slot:head>
                @foreach ($categories as $c)
                    <tr>
                        <td data-label="Name">
                            @if (! $bin && auth()->user()->can('notes.edit'))
                                <form method="POST" action="{{ route('workspace.notes.categories.update', $c->id) }}" class="d-flex gap-2" novalidate>
                                    @csrf @method('PUT')
                                    <input type="text" name="name" value="{{ $c->name }}" maxlength="100" class="form-control form-control-sm" aria-label="Name of {{ $c->name }}">
                                    <x-button type="submit" variant="default" size="sm">Rename</x-button>
                                </form>
                            @else
                                <span class="pmm-cell-title">{{ $c->name }}</span>
                            @endif
                        </td>
                        <td data-label="Notes">
                            @php $n = (int) ($counts[$c->id] ?? 0); @endphp
                            @if ($n && ! $bin)<a href="{{ route('workspace.notes.index', ['category' => $c->id]) }}">{{ $n }}</a>@else{{ $n }}@endif
                        </td>
                        <td class="col-actions">
                            @if ($bin)
                                @include('workspace._bin-actions', ['module' => 'notes', 'key' => $c->id, 'name' => $c->name,
                                    'restore' => route('workspace.notes.categories.restore', $c->id), 'force' => route('workspace.notes.categories.force-delete', $c->id)])
                            @else
                                @can('notes.delete')
                                    <form method="POST" action="{{ route('workspace.notes.categories.destroy', $c->id) }}">@csrf @method('DELETE')
                                        <x-button type="submit" variant="outline-danger" size="sm" icon="icon-trash-2" :icon-only="true" :label="'Delete '.$c->name" />
                                    </form>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @endforeach
                <x-slot:emptyState>
                    @if ($bin)
                        <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted note categories appear here.</x-state>
                    @else
                        <x-state kind="empty" icon="icon-folder" title="No categories yet">Add one here or while writing a note.</x-state>
                    @endif
                </x-slot:emptyState>
            </x-table>
            <x-form.error name="name" />
        </div>
        @can('notes.create')
            <div class="col-lg-4">
                <x-section title="Add a category">
                    <form method="POST" action="{{ route('workspace.notes.categories.store') }}" novalidate>
                        @csrf
                        <x-form.input name="name" label="Name" maxlength="100" :required="true" placeholder="For example Tax" />
                        <x-button type="submit" icon="icon-plus">Add category</x-button>
                    </form>
                </x-section>
            </div>
        @endcan
    </div>
</x-layouts.app>
