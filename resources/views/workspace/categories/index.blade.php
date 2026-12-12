{{--
    Income and expense categories with one level of subcategories. System categories (lock badge) are used by
    the calculation rules: they can be renamed, never archived or deleted. Tags arrive in a later phase.
--}}
<x-layouts.app title="Categories">
    <x-page-header title="Categories" subtitle="Group your income and expenses. Archive a category to hide it from new entries while keeping it on old ones.">
        @can('categories.create')
            <x-slot:actions><x-button :href="route('workspace.categories.create', ['kind' => $kind])" icon="icon-plus">Add category</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    @if (! $bin)
        <ul class="nav nav-tabs mb-3" aria-label="Category type">
            @foreach (\App\Services\Finance\CategoryManager::KINDS as $value => $label)
                <li class="nav-item"><a @class(['nav-link', 'active' => $kind === $value]) @if ($kind === $value) aria-current="page" @endif href="{{ route('workspace.categories.index', ['kind' => $value] + ($showArchived ? ['archived' => 1] : [])) }}">{{ $label }}</a></li>
            @endforeach
        </ul>
    @endif
    @include('workspace._bin-note')

    @if ($bin)
        <x-table label="Deleted categories" :empty="$deleted->isEmpty()">
            <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.categories.index', 'label' => 'All categories', 'module' => 'categories'])</x-slot:tabs>
            <x-slot:head><th scope="col">Category</th><th scope="col">Type</th><th scope="col">Parent</th><th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th></x-slot:head>
            @foreach ($deleted as $category)
                <tr>
                    <td data-label="Category"><span class="pmm-cell-title">{{ $category->name }}</span></td>
                    <td data-label="Type">{{ \App\Services\Finance\CategoryManager::KINDS[$category->kind] ?? $category->kind }}</td>
                    <td data-label="Parent">{{ $category->parent?->name ?? '—' }}</td>
                    <td class="col-actions">
                        @include('workspace._bin-actions', ['module' => 'categories', 'key' => $category->id, 'name' => $category->name,
                            'restore' => route('workspace.categories.restore', $category->id), 'force' => route('workspace.categories.force-delete', $category->id)])
                    </td>
                </tr>
            @endforeach
            <x-slot:emptyState><x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Deleted categories appear here.</x-state></x-slot:emptyState>
            <x-slot:footer><x-table.pagination :paginator="$deleted" /></x-slot:footer>
        </x-table>
    @else
        <x-table :label="\App\Services\Finance\CategoryManager::KINDS[$kind].' categories'" :empty="$groups->isEmpty()" :tabs-inline="true">
            <x-slot:tabs>@include('workspace._bin-switch', ['route' => 'workspace.categories.index', 'label' => 'All categories', 'module' => 'categories'])</x-slot:tabs>
            <x-slot:toolbar>
                <x-table.toolbar placeholder="Search categories…" :keep="['kind']">
                    <div class="form-check form-switch m-0 align-self-center">
                        <input class="form-check-input" type="checkbox" role="switch" id="show-archived" name="archived" value="1" @checked($showArchived) data-auto-submit>
                        <label class="form-check-label fs-sm" for="show-archived">Show archived</label>
                    </div>
                </x-table.toolbar>
            </x-slot:toolbar>
            <x-slot:head><th scope="col">Category</th><th scope="col">Transactions</th><th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th></x-slot:head>
            @foreach ($groups as $group)
                @include('workspace.categories._row', ['category' => $group['category'], 'child' => false])
                @foreach ($group['children'] as $child)
                    @include('workspace.categories._row', ['category' => $child, 'child' => true])
                @endforeach
            @endforeach
            <x-slot:emptyState>
                @if (request()->filled('q'))
                    <x-state kind="no-results">No categories match your search.</x-state>
                @else
                    <x-state kind="empty" icon="icon-tags" title="No categories yet">Add categories such as Groceries or Salary to group your entries.
                        @can('categories.create')<x-slot:action><x-button :href="route('workspace.categories.create', ['kind' => $kind])" icon="icon-plus">Add category</x-button></x-slot:action>
                    @endcan
                    </x-state>
                @endif
            </x-slot:emptyState>
        </x-table>
    @endif
</x-layouts.app>
