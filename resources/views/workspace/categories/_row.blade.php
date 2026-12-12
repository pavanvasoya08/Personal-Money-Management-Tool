{{-- One category row (main or sub). --}}
@php $c = $category; $n = (int) ($counts[$c->id] ?? 0); @endphp
<tr>
    <td data-label="Category" @class(['pmm-category-child' => $child])>
        <div class="d-flex align-items-center gap-2">
            <span class="pmm-category-dot tone-{{ $c->color_token ?? 'muted' }}" aria-hidden="true"><i class="{{ \App\View\Icon::cls($c->icon, $child ? 'icon-dot' : 'icon-tag') }}"></i></span>
            <span class="pmm-cell-title">{{ $c->name }}</span>
            @if ($c->system_key)<x-badge icon="icon-lock">System</x-badge>@endif
            @if ($c->is_archived)<x-badge>Archived</x-badge>@endif
        </div>
    </td>
    <td data-label="Transactions">
        @if ($n && auth()->user()->can('transactions.view'))
            <a href="{{ route('workspace.transactions.index', ['category' => $c->id]) }}">{{ $n }}</a>
        @else
            {{ $n }}
        @endif
    </td>
    <td class="col-actions">
        <x-dropdown-actions :label="'Actions for '.$c->name">
            @can('categories.edit')<x-dropdown-item :href="route('workspace.categories.edit', $c->id)" icon="icon-pencil">{{ $c->system_key ? 'Rename' : 'Edit' }}</x-dropdown-item>@endcan
            @if (! $child && ! $c->system_key && ! $c->is_archived)
                @can('categories.create')<x-dropdown-item :href="route('workspace.categories.create', ['kind' => $c->kind, 'parent' => $c->id])" icon="icon-plus">Add subcategory</x-dropdown-item>@endcan
            @endif
            @if (! $c->system_key)
                @can('categories.edit')
                    @if ($c->is_archived)
                        <x-dropdown-item :action="route('workspace.categories.archive', $c->id).'?unarchive=1'" icon="icon-upload">Unarchive</x-dropdown-item>
                    @else
                        <x-dropdown-item :action="route('workspace.categories.archive', $c->id)" icon="icon-archive">Archive</x-dropdown-item>
                    @endif
                @endcan
                @can('categories.delete')
                    <x-dropdown-item divider />
                    <x-dropdown-item :modal="'delete-'.$c->id" icon="icon-trash-2" danger>Delete</x-dropdown-item>
                @endcan
            @endif
        </x-dropdown-actions>
        @if (! $c->system_key)
            @can('categories.delete')
                @push('modals')
                    <x-confirm-modal :id="'delete-'.$c->id" :title="'Delete '.$c->name.'?'" :action="route('workspace.categories.destroy', $c->id)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">A category that transactions or subcategories use cannot be deleted. Archive it instead to hide it from new entries.</x-confirm-modal>
                @endpush
            @endcan
        @endif
    </td>
</tr>
