<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\NoteCategory;
use App\Services\Notes\NoteCategoryManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Note categories, managed on one page under Notes (notes.* keys). Addressed by id: they have no reference. */
class NoteCategoriesController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $categories = ($bin ? NoteCategory::onlyTrashed() : NoteCategory::query())->ownedBy($user)->orderBy('name')->get();

        return view('workspace.notes.categories', [
            'categories' => $categories, 'bin' => $bin,
            'counts' => DB::table('notes')->where('user_id', $user->getKey())->whereNull('deleted_at')->whereNotNull('note_category_id')
                ->groupBy('note_category_id')->selectRaw('note_category_id, COUNT(*) AS n')->pluck('n', 'note_category_id'),
        ]);
    }

    public function store(Request $request, NoteCategoryManager $categories): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        return $this->attempt(fn () => $categories->create($request->user(), $data['name']),
            fn (NoteCategory $c) => $this->done('workspace.notes.categories.index', [], 'Category added', $c->name.' is ready to use.'));
    }

    public function update(Request $request, NoteCategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, NoteCategory::class, $id, 'update', column: 'id');
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        return $this->attempt(fn () => $categories->rename($request->user(), $category, $data['name']),
            fn () => $this->done('workspace.notes.categories.index', [], 'Category renamed'));
    }

    public function destroy(Request $request, NoteCategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, NoteCategory::class, $id, 'delete', column: 'id');

        return $this->attempt(fn () => $categories->delete($request->user(), $category),
            fn () => $this->done('workspace.notes.categories.index', [], 'Moved to the Recycle Bin'));
    }

    public function restore(Request $request, NoteCategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, NoteCategory::class, $id, 'restore', trashed: true, column: 'id');

        return $this->attempt(fn () => $categories->restore($request->user(), $category),
            fn () => $this->done('workspace.notes.categories.index', [], 'Category restored'));
    }

    public function forceDelete(Request $request, NoteCategoryManager $categories, string $id): RedirectResponse
    {
        $category = $this->owned($request, NoteCategory::class, $id, 'forceDelete', trashed: true, column: 'id');

        return $this->attempt(fn () => $categories->forceDelete($request->user(), $category),
            fn () => $this->done('workspace.notes.categories.index', ['view' => 'deleted'], 'Deleted permanently'));
    }
}
