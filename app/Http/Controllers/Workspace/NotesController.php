<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Attachment;
use App\Models\Note;
use App\Models\NoteCategory;
use App\Models\NoteLink;
use App\Models\Tag;
use App\Services\Notes\NoteManager;
use App\Services\Notes\TagSync;
use App\Services\Records\RecordTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Personal Finance Notes (NTE; MRD Part 20), permission notes.*. Private to the owner. */
class NotesController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $q = trim((string) $request->query('q'));
        $tag = (string) $request->query('tag');
        $notes = ($bin ? Note::onlyTrashed() : Note::query())->ownedBy($user)->with('noteCategory')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('title', 'like', $this->like($q))->orWhere('body_text', 'like', $this->like($q))->orWhere('reference', 'like', $this->like($q))))
            ->when($request->filled('category'), fn ($query) => $query->where('note_category_id', (string) $request->query('category')))
            ->when($tag !== '', fn ($query) => $query->whereIn('id', DB::table('taggables')->where('user_id', $user->getKey())->where('taggable_type', 'note')->where('tag_id', $tag)->whereNull('deleted_at')->select('taggable_id')))
            ->when($request->query('pinned') === '1', fn ($query) => $query->where('is_pinned', true))
            ->orderByDesc('is_pinned')->orderByDesc('updated_at')->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();
        $ids = $notes->getCollection()->modelKeys();

        return view('workspace.notes.index', [
            'notes' => $notes, 'bin' => $bin,
            'tags' => TagSync::namesFor((string) $user->getKey(), 'note', $ids),
            'links' => DB::table('note_links')->where('user_id', $user->getKey())->whereIn('note_id', $ids)->groupBy('note_id')->selectRaw('note_id, COUNT(*) AS n')->pluck('n', 'note_id'),
            'categories' => NoteCategory::query()->ownedBy($user)->orderBy('name')->get(['id', 'name']),
            'allTags' => Tag::query()->ownedBy($user)->whereIn('id', DB::table('taggables')->where('user_id', $user->getKey())->where('taggable_type', 'note')->select('tag_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request, RecordTargets $targets): View
    {
        $link = (string) $request->query('link');

        return view('workspace.notes.form', ['note' => null, 'tags' => '', 'link' => $targets->resolve($request->user(), $link, RecordTargets::NOTE_LINKS) ? $link : null] + $this->formData($request));
    }

    public function store(Request $request, NoteManager $notes): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['link' => ['nullable', 'string', 'max:40']]);

        return $this->attempt(fn () => $notes->create($request->user(), $data + ['is_pinned' => $request->boolean('is_pinned')]),
            fn (Note $note) => $this->done('workspace.notes.show', $note->reference, 'Note added'));
    }

    public function show(Request $request, RecordTargets $targets, string $reference): View
    {
        $note = $this->owned($request, Note::class, $reference);
        $user = $request->user();
        $links = NoteLink::query()->ownedBy($user)->where('note_id', $note->getKey())->orderBy('created_at')->get();

        return view('workspace.notes.show', [
            'note' => $note->load('noteCategory'),
            'tags' => TagSync::namesFor((string) $user->getKey(), 'note', [(string) $note->getKey()])[(string) $note->getKey()] ?? [],
            'links' => $links,
            'targets' => $targets->describe($user, $links->map(fn ($l) => [$l->linkable_type, $l->linkable_id])),
            'attachments' => $user->can('documents.view') ? Attachment::query()->ownedBy($user)->where('attachable_type', 'note')->where('attachable_id', $note->getKey())->latest()->get() : collect(),
        ]);
    }

    public function edit(Request $request, string $reference): View
    {
        $note = $this->owned($request, Note::class, $reference, 'update');

        return view('workspace.notes.form', [
            'note' => $note, 'link' => null,
            'tags' => implode(', ', TagSync::namesFor((string) $request->user()->getKey(), 'note', [(string) $note->getKey()])[(string) $note->getKey()] ?? []),
        ] + $this->formData($request));
    }

    public function update(Request $request, NoteManager $notes, string $reference): RedirectResponse
    {
        $note = $this->owned($request, Note::class, $reference, 'update');
        $data = $request->validate($this->rules());

        return $this->attempt(fn () => $notes->update($request->user(), $note, $data + ['is_pinned' => $request->boolean('is_pinned')]),
            fn () => $this->done('workspace.notes.show', $note->reference, 'Note saved'));
    }

    public function pin(Request $request, NoteManager $notes, string $reference): RedirectResponse
    {
        $note = $this->owned($request, Note::class, $reference, 'update');
        $pinned = $notes->togglePin($request->user(), $note);

        return back()->with('toasts', [['title' => $pinned ? 'Note pinned' : 'Note unpinned', 'message' => $pinned ? 'Pinned notes stay at the top of the list.' : null, 'tone' => 'success']]);
    }

    public function link(Request $request, NoteManager $notes, string $reference): RedirectResponse
    {
        $note = $this->owned($request, Note::class, $reference, 'update');
        $data = $request->validate(['link_type' => ['required', 'string', 'in:'.implode(',', RecordTargets::NOTE_LINKS)], 'link_reference' => ['required', 'string', 'max:20']]);

        return $this->attempt(fn () => $notes->link($request->user(), $note, $data['link_type'].':'.strtoupper(trim($data['link_reference']))),
            fn () => $this->done('workspace.notes.show', $note->reference, 'Link added'));
    }

    public function unlink(Request $request, NoteManager $notes, string $reference, string $link): RedirectResponse
    {
        $note = $this->owned($request, Note::class, $reference, 'update');

        return $this->attempt(fn () => $notes->unlink($request->user(), $note, $link),
            fn () => $this->done('workspace.notes.show', $note->reference, 'Link removed', 'The linked record is not changed.'));
    }

    public function destroy(Request $request, NoteManager $notes, string $reference): RedirectResponse
    {
        $note = $this->owned($request, Note::class, $reference, 'delete');

        return $this->attempt(fn () => $notes->delete($request->user(), $note),
            fn () => $this->done('workspace.notes.index', [], 'Moved to the Recycle Bin', 'You can restore '.$note->reference.' from the Recycle Bin.'));
    }

    public function restore(Request $request, NoteManager $notes, string $reference): RedirectResponse
    {
        $note = $this->owned($request, Note::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $notes->restore($request->user(), $note),
            fn () => $this->done('workspace.notes.index', [], 'Note restored'));
    }

    public function forceDelete(Request $request, NoteManager $notes, string $reference): RedirectResponse
    {
        $note = $this->owned($request, Note::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $notes->forceDelete($request->user(), $note),
            fn () => $this->done('workspace.notes.index', ['view' => 'deleted'], 'Deleted permanently', 'Its links, tags and attached files were removed too.'));
    }

    /** @return array<string, mixed> */
    private function formData(Request $request): array
    {
        return ['categories' => NoteCategory::query()->ownedBy($request->user())->orderBy('name')->pluck('name', 'id')->all()];
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string'],
            'note_category_id' => ['nullable', 'string', 'size:26'],
            'new_category' => ['nullable', 'string', 'max:100'],
            'tags' => ['nullable', 'string', 'max:700'],
        ];
    }
}
