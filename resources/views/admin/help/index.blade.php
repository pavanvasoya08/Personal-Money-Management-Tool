{{-- Help articles for the Super Admin (A1-11): every status; never deleted (publish / unpublish). --}}
@php $statuses = \App\Services\Help\HelpEditor::STATUSES; @endphp
<x-layouts.app title="Help articles" workspace="admin">
    <x-page-header title="Help articles" subtitle="Guides readers see in Help & Guides. Unpublishing hides an article; articles are never deleted.">
        <x-slot:actions>
            @can('admin.help.categories')<x-button :href="route('admin.help.categories')" variant="default" icon="icon-folder">Categories</x-button>@endcan
            @can('admin.help.create')<x-button :href="route('admin.help.create')" icon="icon-plus">New article</x-button>@endcan
        </x-slot:actions>
    </x-page-header>
    <x-table label="Help articles" :empty="$articles->isEmpty()">
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search title or address…" :keep="['status']">
                <select name="status" class="form-select w-auto" aria-label="Status" data-auto-submit>
                    <option value="">Status: All</option>
                    @foreach ($statuses as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:head>
            <th scope="col">Article</th><th scope="col">Category</th><th scope="col">Visible to</th><th scope="col">Status</th><th scope="col">Last updated</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($articles as $a)
            <tr>
                <td data-label="Article"><span class="pmm-cell-title">{{ $a->title }}</span><div class="pmm-cell-sub">/help/{{ $a->slug }}</div></td>
                <td data-label="Category">{{ $a->helpCategory?->name }}</td>
                <td data-label="Visible to" class="fs-sm">{{ $a->required_permission_key ? 'Users with '.$a->required_permission_key : 'Everyone signed in' }}</td>
                <td data-label="Status"><x-status-badge :status="$a->status" :label="$statuses[$a->status] ?? $a->status" /></td>
                <td data-label="Last updated" class="text-nowrap">{{ \App\View\Display::date($a->content_updated_at) }}</td>
                <td class="col-actions">
                    <x-dropdown-actions :label="'Actions for '.$a->title">
                        @can('admin.help.edit')<x-dropdown-item :href="route('admin.help.edit', $a->id)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                        @if ($a->status !== 'published')
                            @can('admin.help.publish')<x-dropdown-item :action="route('admin.help.publish', $a->id)" icon="icon-eye">Publish</x-dropdown-item>@endcan
                        @else
                            @can('admin.help.unpublish')<x-dropdown-item :action="route('admin.help.unpublish', $a->id)" icon="icon-eye-off">Unpublish</x-dropdown-item>@endcan
                        @endif
                    </x-dropdown-actions>
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'status']))
                <x-state kind="no-results">No articles match.</x-state>
            @else
                <x-state kind="empty" icon="icon-book-open" title="No articles yet">Run <code>php artisan pmm:help-guides</code> to add the starter guides, or write a new article.</x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$articles" /></x-slot:footer>
    </x-table>
</x-layouts.app>
