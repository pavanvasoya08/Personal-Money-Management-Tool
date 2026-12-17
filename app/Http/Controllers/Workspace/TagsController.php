<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Tag;
use App\Services\Notes\TagManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Tags (MIS-001; categories.* keys): the user's tags with how many transactions and notes use each, rename,
 * Recycle Bin. Tags are added by typing them on a transaction or a note. Addressed by id (no display reference).
 */
class TagsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $tags = ($bin ? Tag::onlyTrashed() : Tag::query())->ownedBy($user)
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', $this->like((string) $request->query('q'))))
            ->orderBy('name')->get();
        $count = fn (string $type, string $table) => DB::table('taggables as tg')->join($table.' as r', fn ($j) => $j->on('r.id', '=', 'tg.taggable_id')->on('r.user_id', '=', 'tg.user_id'))
            ->where('tg.user_id', $user->getKey())->where('tg.taggable_type', $type)->whereNull('r.deleted_at')
            ->groupBy('tg.tag_id')->selectRaw('tg.tag_id, COUNT(*) AS n')->pluck('n', 'tg.tag_id');

        return view('workspace.tags.index', [
            'tags' => $tags, 'bin' => $bin,
            'transactions' => $count('transaction', 'transactions'),
            'notes' => $count('note', 'notes'),
        ]);
    }

    public function update(Request $request, TagManager $tags, string $id): RedirectResponse
    {
        $tag = $this->owned($request, Tag::class, $id, 'update', column: 'id');
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        return $this->attempt(fn () => $tags->rename($request->user(), $tag, $data['name']),
            fn () => $this->done('workspace.tags.index', [], 'Tag renamed'));
    }

    public function destroy(Request $request, TagManager $tags, string $id): RedirectResponse
    {
        $tag = $this->owned($request, Tag::class, $id, 'delete', column: 'id');

        return $this->attempt(fn () => $tags->delete($request->user(), $tag),
            fn () => $this->done('workspace.tags.index', [], 'Moved to the Recycle Bin', 'It is hidden from its transactions and notes until you restore it.'));
    }

    public function restore(Request $request, TagManager $tags, string $id): RedirectResponse
    {
        $tag = $this->owned($request, Tag::class, $id, 'restore', trashed: true, column: 'id');

        return $this->attempt(fn () => $tags->restore($request->user(), $tag),
            fn () => $this->done('workspace.tags.index', [], 'Tag restored'));
    }

    public function forceDelete(Request $request, TagManager $tags, string $id): RedirectResponse
    {
        $tag = $this->owned($request, Tag::class, $id, 'forceDelete', trashed: true, column: 'id');

        return $this->attempt(fn () => $tags->forceDelete($request->user(), $tag),
            fn () => $this->done('workspace.tags.index', ['view' => 'deleted'], 'Deleted permanently', 'The tag was removed from its records; the records themselves are unchanged.'));
    }
}
