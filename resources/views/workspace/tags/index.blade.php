{{-- Tags (MIS-001): the user's tags with their transactions and notes, rename, Recycle Bin. Tags are added by typing them on a record. --}}
<x-layouts.app title="Tags">
    <x-page-header title="Tags" subtitle="Labels you add to transactions and notes, such as “trip” or “office”. Tags never change balances or totals." />
    @include('workspace._bin-note')
    <x-table label="Tags" :empty="$tags->isEmpty()">
        <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.tags.index', 'label' => 'All tags', 'module' => 'categories'])</x-slot:tabs>
        <x-slot:toolbar><x-table.toolbar placeholder="Search tags…" :keep="['view']" /></x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Tag</th><th scope="col">Transactions</th><th scope="col">Notes</th><th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($tags as $tag)
            @php $t = (int) ($transactions[$tag->id] ?? 0); $n = (int) ($notes[$tag->id] ?? 0); @endphp
            <tr>
                <td data-label="Tag">
                    @if (! $bin && auth()->user()->can('categories.edit'))
                        <form method="POST" action="{{ route('workspace.tags.update', $tag->id) }}" class="d-flex gap-2 pmm-inline-rename" novalidate>
                            @csrf @method('PUT')
                            <input type="text" name="name" value="{{ $tag->name }}" maxlength="60" class="form-control form-control-sm" aria-label="Name of tag {{ $tag->name }}">
                            <x-button type="submit" variant="default" size="sm">Rename</x-button>
                        </form>
                    @else
                        <span class="pmm-cell-title">{{ $tag->name }}</span>
                    @endif
                </td>
                <td data-label="Transactions">
                    @if ($t && ! $bin && auth()->user()->can('transactions.view'))<a href="{{ route('workspace.transactions.index', ['tag' => $tag->name]) }}">{{ $t }}</a>@else{{ $t }}@endif
                </td>
                <td data-label="Notes">{{ $n }}</td>
                <td class="col-actions">
                    @if ($bin)
                        @include('workspace._bin-actions', ['module' => 'categories', 'key' => $tag->id, 'name' => $tag->name,
                            'restore' => route('workspace.tags.restore', $tag->id), 'force' => route('workspace.tags.force-delete', $tag->id)])
                    @else
                        @can('categories.delete')
                            <form method="POST" action="{{ route('workspace.tags.destroy', $tag->id) }}">@csrf @method('DELETE')
                                <x-button type="submit" variant="outline-danger" size="sm" icon="icon-trash-2" :icon-only="true" :label="'Delete tag '.$tag->name" />
                            </form>
                        @endcan
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if ($bin)
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted tags appear here.</x-state>
            @elseif (request()->filled('q'))
                <x-state kind="no-results">No tags match your search.</x-state>
            @else
                <x-state kind="empty" icon="icon-tags" title="No tags yet">Type tags in the Tags field when you add a transaction or a note, separated by commas.</x-state>
            @endif
        </x-slot:emptyState>
    </x-table>
    <x-form.error name="name" />
</x-layouts.app>
