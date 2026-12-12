<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Category;
use App\Services\Finance\CategoryManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Income and expense categories with one level of subcategories; permission categories.*. Tags arrive later. */
class CategoriesController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $kind = array_key_exists((string) $request->query('kind'), CategoryManager::KINDS) ? (string) $request->query('kind') : 'expense';
        $showArchived = $request->boolean('archived');

        if ($bin) {
            $deleted = Category::onlyTrashed()->ownedBy($user)->with(['parent' => fn ($q) => $q->withTrashed()])->orderBy('name')->paginate($this->perPage($request))->withQueryString();

            return view('workspace.categories.index', ['bin' => true, 'deleted' => $deleted, 'kind' => $kind, 'showArchived' => $showArchived, 'groups' => collect(), 'counts' => collect()]);
        }

        $all = Category::query()->ownedBy($user)->where('kind', $kind)
            ->when(! $showArchived, fn ($q) => $q->where('is_archived', false))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', $this->like((string) $request->query('q'))))
            ->orderBy('sort_order')->orderBy('name')->get();
        $parents = $all->whereNull('parent_id');
        // A matching subcategory keeps its parent visible during a search.
        $missingParents = $all->whereNotNull('parent_id')->pluck('parent_id')->diff($parents->modelKeys())->unique();
        if ($missingParents->isNotEmpty()) {
            $parents = $parents->merge(Category::query()->ownedBy($user)->whereKey($missingParents->all())->get())->sortBy(['sort_order', 'name']);
        }
        $groups = $parents->map(fn (Category $p) => ['category' => $p, 'children' => $all->where('parent_id', $p->getKey())->values()])->values();
        $counts = DB::table('transactions')->where('user_id', $user->getKey())->whereNull('deleted_at')->whereIn('category_id', $all->modelKeys())
            ->groupBy('category_id')->selectRaw('category_id AS id, COUNT(*) AS n')->pluck('n', 'id');

        return view('workspace.categories.index', ['bin' => false, 'groups' => $groups, 'counts' => $counts, 'kind' => $kind, 'showArchived' => $showArchived, 'deleted' => null]);
    }

    public function create(Request $request): View
    {
        $kind = array_key_exists((string) $request->query('kind'), CategoryManager::KINDS) ? (string) $request->query('kind') : 'expense';

        return view('workspace.categories.form', ['category' => null, 'kind' => $kind, 'parentId' => $request->query('parent'), 'parents' => $this->parents($request, null)]);
    }

    public function store(Request $request, CategoryManager $categories): RedirectResponse
    {
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $categories->create($request->user(), $data),
            fn (Category $category) => $this->done('workspace.categories.index', ['kind' => $category->kind], 'Category added', $category->name.' was added.'));
    }

    public function edit(Request $request, string $id): View
    {
        $category = $this->owned($request, Category::class, $id, 'update', column: 'id');

        return view('workspace.categories.form', ['category' => $category, 'kind' => $category->kind, 'parentId' => $category->parent_id, 'parents' => $this->parents($request, $category)]);
    }

    public function update(Request $request, CategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, Category::class, $id, 'update', column: 'id');
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $categories->update($request->user(), $category, $data),
            fn (Category $category) => $this->done('workspace.categories.index', ['kind' => $category->kind], 'Category updated'));
    }

    public function archive(Request $request, CategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, Category::class, $id, 'update', column: 'id');
        $archive = ! $request->boolean('unarchive');

        return $this->attempt(fn () => $categories->setArchived($request->user(), $category, $archive),
            fn () => $this->done('workspace.categories.index', ['kind' => $category->kind] + ($archive ? [] : ['archived' => 1]), $archive ? 'Category archived' : 'Category unarchived',
                $archive ? 'It stays on existing records and is hidden from new entries.' : ''));
    }

    public function destroy(Request $request, CategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, Category::class, $id, 'delete', column: 'id');

        return $this->attempt(fn () => $categories->delete($request->user(), $category),
            fn () => $this->done('workspace.categories.index', ['kind' => $category->kind], 'Moved to the Recycle Bin'));
    }

    public function restore(Request $request, CategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, Category::class, $id, 'restore', trashed: true, column: 'id');

        return $this->attempt(fn () => $categories->restore($request->user(), $category),
            fn () => $this->done('workspace.categories.index', ['kind' => $category->kind], 'Category restored'));
    }

    public function forceDelete(Request $request, CategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, Category::class, $id, 'forceDelete', trashed: true, column: 'id');

        return $this->attempt(fn () => $categories->forceDelete($request->user(), $category),
            fn () => $this->done('workspace.categories.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** Main categories (no parent, not system) that can hold subcategories, grouped by kind for the form. */
    private function parents(Request $request, ?Category $except): array
    {
        return Category::query()->ownedBy($request->user())->whereNull('parent_id')->whereNull('system_key')
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->orderBy('name')->get(['id', 'name', 'kind'])
            ->groupBy('kind')->map(fn ($items) => $items->pluck('name', 'id')->all())->all();
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(array_keys(CategoryManager::KINDS))],
            'parent_id' => ['nullable', 'string', 'size:26'],
            'icon' => ['nullable', 'regex:'.CategoryManager::ICON_PATTERN],
            'color_token' => ['nullable', Rule::in(array_keys(CategoryManager::COLORS))],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
        ];
    }
}
