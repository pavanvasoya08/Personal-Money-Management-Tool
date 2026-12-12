{{-- Add or edit a category. A system category can only be renamed (and given an icon or colour). --}}
@php
    $editing = $category !== null;
    $system = $editing && $category->system_key !== null;
    $title = $editing ? 'Edit '.$category->name : 'Add category';
    $selectedKind = old('kind', $kind);
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Categories', 'href' => route('workspace.categories.index', ['kind' => $kind])], ['label' => $editing ? $category->name : 'New']]" />
    @if ($system)
        <x-alert tone="secondary">This is a system category used by the calculation rules. You can rename it; it cannot be moved, archived or deleted.</x-alert>
    @endif
    <form method="POST" action="{{ $editing ? route('workspace.categories.update', $category->id) : route('workspace.categories.store') }}" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-section title="Category" class="mb-3">
            <div class="row g-3">
                <x-form.input name="name" label="Name" :value="$category?->name" :required="true" maxlength="100" col="col-md-6" />
                @if ($system)
                    <input type="hidden" name="kind" value="{{ $category->kind }}">
                @else
                    <x-form.select name="kind" label="Type" :options="\App\Services\Finance\CategoryManager::KINDS" :value="$selectedKind" :placeholder="null" :required="true" col="col-md-6" />
                    <x-form.select name="parent_id" label="Parent category" :value="old('parent_id', $parentId)" placeholder="None — a main category" col="col-md-6" help="Subcategories go one level deep and share the parent's type.">
                        @foreach (\App\Services\Finance\CategoryManager::KINDS as $value => $label)
                            @if (! empty($parents[$value]))
                                <optgroup label="{{ $label }}">
                                    @foreach ($parents[$value] as $id => $name)<option value="{{ $id }}" @selected(old('parent_id', $parentId) === $id)>{{ $name }}</option>@endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </x-form.select>
                @endif
                <x-form.select name="color_token" label="Colour" :options="\App\Services\Finance\CategoryManager::COLORS" :value="$category?->color_token" placeholder="Default" col="col-md-3" />
                <x-form.input name="icon" label="Icon" :value="$category?->icon" placeholder="icon-shopping-cart" maxlength="43" col="col-md-3" help="A Lucide icon name from lucide.dev/icons with icon- in front, for example icon-shopping-cart." />
                <x-form.input type="number" name="sort_order" label="Order" :value="$category?->sort_order ?? 0" min="0" max="9999" col="col-md-3" help="Lower numbers are listed first." />
            </div>
        </x-section>
        <x-form.actions>
            <x-button :href="route('workspace.categories.index', ['kind' => $kind])" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save changes' : 'Add category' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
