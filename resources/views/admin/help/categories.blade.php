{{-- Help categories (Super Admin): rename, reorder, hide. Never deleted; a hidden category hides its articles from readers. --}}
<x-layouts.app title="Help categories" workspace="admin">
    <x-page-header title="Help categories" :breadcrumbs="[['label' => 'Help articles', 'href' => route('admin.help.index')], ['label' => 'Categories']]" subtitle="Lower numbers come first. Hiding a category hides its articles from readers." />
    <div class="row g-3">
        <div class="col-lg-8">
            <x-table label="Help categories" :empty="$categories->isEmpty()">
                <x-slot:head><th scope="col">Category</th><th scope="col">Articles</th></x-slot:head>
                @foreach ($categories as $c)
                    <tr>
                        <td data-label="Category">
                            <form method="POST" action="{{ route('admin.help.categories.update', $c->id) }}" class="row g-2 align-items-center" novalidate>
                                @csrf @method('PUT')
                                <div class="col-sm-5"><input type="text" name="name" value="{{ $c->name }}" maxlength="100" class="form-control form-control-sm" aria-label="Name"></div>
                                <div class="col-sm-2"><input type="number" name="sort_order" value="{{ $c->sort_order }}" min="0" max="999" class="form-control form-control-sm" aria-label="Order"></div>
                                <div class="col-sm-3"><div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="is_visible" value="1" id="vis-{{ $c->id }}" @checked($c->is_visible)><label class="form-check-label" for="vis-{{ $c->id }}">Visible</label></div></div>
                                <div class="col-sm-2"><x-button type="submit" variant="default" size="sm">Save</x-button></div>
                            </form>
                        </td>
                        <td data-label="Articles">{{ (int) ($counts[$c->id] ?? 0) }}</td>
                    </tr>
                @endforeach
                <x-slot:emptyState><x-state kind="empty" icon="icon-folder" title="No categories yet">Add the first one.</x-state></x-slot:emptyState>
            </x-table>
            <x-form.error name="name" />
        </div>
        <div class="col-lg-4">
            <x-section title="Add a category">
                <form method="POST" action="{{ route('admin.help.categories.store') }}" novalidate>
                    @csrf
                    <x-form.input name="name" label="Name" maxlength="100" :required="true" />
                    <x-form.input type="number" name="sort_order" label="Order" value="100" min="0" max="999" />
                    <x-button type="submit" icon="icon-plus">Add category</x-button>
                </form>
            </x-section>
        </div>
    </div>
</x-layouts.app>
