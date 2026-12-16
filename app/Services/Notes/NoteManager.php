<?php

namespace App\Services\Notes;

use App\Models\Note;
use App\Models\NoteCategory;
use App\Models\NoteLink;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use App\Services\Records\RecordTargets;
use App\Services\References\ReferenceAllocator;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;

/**
 * Personal Finance Notes (MRD Part 20; NTE). Private to the owner: no administrative permission reads them. The
 * body is rich text, cleaned on the server (HTML Purifier, D-18) with a plain-text copy for search. A note has an
 * optional category, tags, a pin, and links to the owner's transactions, goals, loans, EMI plans and accounts.
 * The activity log records which fields changed, never the text.
 */
final class NoteManager
{
    public const MAX_LINKS = 20;

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly TagSync $tags,
        private readonly RecordTargets $targets,
        private readonly NoteCategoryManager $categories,
    ) {}

    public function create(User $owner, array $data): Note
    {
        return DB::transaction(function () use ($owner, $data): Note {
            $note = Note::newForOwner($owner, $this->attributes($owner, $data));
            $note->reference = $this->references->next($owner, 'NTE');
            $note->created_by = $owner->getKey();
            $note->save();
            $this->tags->sync($owner, 'note', (string) $note->getKey(), TagSync::parse($data['tags'] ?? null));
            if (filled($data['link'] ?? null)) {
                $this->link($owner, $note, (string) $data['link'], log: false);
            }
            $this->history->record($owner, 'notes.created', 'notes', 'Note added', $note);

            return $note;
        });
    }

    public function update(User $actor, Note $note, array $data): Note
    {
        return DB::transaction(function () use ($actor, $note, $data): Note {
            $note->fill($this->attributes($actor, $data));
            $changed = array_values(array_diff(array_keys($note->getDirty()), ['body_text']));
            $before = TagSync::namesFor((string) $actor->getKey(), 'note', [(string) $note->getKey()])[(string) $note->getKey()] ?? [];
            $tags = TagSync::parse($data['tags'] ?? null);
            $this->tags->sync($actor, 'note', (string) $note->getKey(), $tags);
            if (array_map('mb_strtolower', $before) != array_map('mb_strtolower', TagSync::namesFor((string) $actor->getKey(), 'note', [(string) $note->getKey()])[(string) $note->getKey()] ?? [])) {
                $changed[] = 'tags';
            }
            $note->updated_by = $actor->getKey();
            $note->save();
            if ($changed !== []) {
                $this->history->record($actor, 'notes.updated', 'notes', 'Note updated', $note, $changed);
            }

            return $note;
        });
    }

    public function togglePin(User $actor, Note $note): bool
    {
        return DB::transaction(function () use ($actor, $note): bool {
            $note->is_pinned = ! $note->is_pinned;
            $note->updated_by = $actor->getKey();
            $note->save();
            $this->history->record($actor, 'notes.updated', 'notes', $note->is_pinned ? 'Note pinned' : 'Note unpinned', $note, ['is_pinned']);

            return $note->is_pinned;
        });
    }

    /** $key is "type:REFERENCE", resolved only among the owner's own records. */
    public function link(User $actor, Note $note, string $key, bool $log = true): NoteLink
    {
        $target = $this->targets->resolve($actor, $key, RecordTargets::NOTE_LINKS);
        if ($target === null) {
            throw new FinanceRuleViolation('Choose one of your transactions, goals, loans, EMI plans or accounts by its reference, for example TXN-000012.', 'link');
        }
        $type = RecordTargets::typeOf($target);
        $existing = NoteLink::query()->ownedBy($actor)->where('note_id', $note->getKey())->where('linkable_type', $type)->where('linkable_id', $target->getKey())->first();
        if ($existing !== null) {
            throw new FinanceRuleViolation('This note is already linked to '.$target->getAttribute('reference').'.', 'link');
        }
        if (NoteLink::query()->ownedBy($actor)->where('note_id', $note->getKey())->count() >= self::MAX_LINKS) {
            throw new FinanceRuleViolation('A note can link to up to '.self::MAX_LINKS.' records.', 'link');
        }

        return DB::transaction(function () use ($actor, $note, $type, $target, $log): NoteLink {
            $link = NoteLink::newForOwner($actor, ['note_id' => $note->getKey(), 'linkable_type' => $type, 'linkable_id' => $target->getKey()]);
            $link->created_by = $actor->getKey();
            $link->save();
            if ($log) {
                $this->history->record($actor, 'notes.updated', 'notes', 'Note linked to '.$target->getAttribute('reference'), $note, ['links']);
            }

            return $link;
        });
    }

    public function unlink(User $actor, Note $note, string $linkId): void
    {
        DB::transaction(function () use ($actor, $note, $linkId): void {
            $deleted = NoteLink::query()->ownedBy($actor)->where('note_id', $note->getKey())->whereKey($linkId)->delete();
            if ($deleted === 0) {
                throw new FinanceRuleViolation('That link no longer exists.', 'link');
            }
            $this->history->record($actor, 'notes.updated', 'notes', 'Note link removed', $note, ['links']);
        });
    }

    public function delete(User $actor, Note $note): void
    {
        $this->lifecycle->softDelete($actor, $note, 'notes', 'this note', '');
    }

    public function restore(User $actor, Note $note): void
    {
        $this->lifecycle->restore($actor, $note, 'notes', 'this note');
    }

    /** Its links cascade; its tags and attached files go through LinkedRecords. */
    public function forceDelete(User $actor, Note $note): void
    {
        $this->lifecycle->forceDelete($actor, $note, 'notes', 'this note', ignoreUses: ['note_links']);
    }

    /** @return array<string, mixed> */
    private function attributes(User $owner, array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            throw new FinanceRuleViolation('Enter a title of up to 200 characters.', 'title');
        }
        if (mb_strlen((string) ($data['body'] ?? '')) > RichText::MAX_LENGTH) {
            throw new FinanceRuleViolation('This note is too long. Split it into two notes.', 'body');
        }
        $body = RichText::clean($data['body'] ?? '', 'notes');

        $categoryId = null;
        if (filled($data['new_category'] ?? null)) {
            if (mb_strlen(trim((string) $data['new_category'])) > 100) {
                throw new FinanceRuleViolation('Enter a category name of up to 100 characters.', 'new_category');
            }
            $existing = NoteCategory::query()->ownedBy($owner)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $data['new_category']))])->value('id');
            $categoryId = $existing ?? $this->categories->create($owner, (string) $data['new_category'])->getKey();
        } elseif (filled($data['note_category_id'] ?? null)) {
            $categoryId = NoteCategory::query()->ownedBy($owner)->whereKey((string) $data['note_category_id'])->value('id');
            if ($categoryId === null) {
                throw new FinanceRuleViolation('Choose one of your note categories.', 'note_category_id');
            }
        }

        return ['title' => $title, 'body_html' => $body['html'], 'body_text' => $body['text'], 'note_category_id' => $categoryId, 'is_pinned' => (bool) ($data['is_pinned'] ?? false)];
    }
}
