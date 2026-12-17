<?php

namespace App\Services\Notes;

use App\Models\Tag;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use Illuminate\Support\Facades\DB;

/**
 * Tags (MIS-001; categories.* keys, "Categories and tags"): labels on transactions and notes that never affect
 * totals. Rename keeps the name unique among the user's non-deleted tags (case ignored). Deletion uses the
 * Recycle Bin (Schema: class A): a tag in the bin is hidden from its records and comes back with them on
 * restore; permanent deletion removes its links (taggables cascade), never the records.
 */
final class TagManager
{
    public function __construct(private readonly FinanceHistory $history, private readonly RecordLifecycle $lifecycle) {}

    public function rename(User $actor, Tag $tag, string $name): void
    {
        DB::transaction(function () use ($actor, $tag, $name): void {
            $tag->name = $this->name($actor, $name, (string) $tag->getKey());
            if ($tag->isDirty('name')) {
                $tag->updated_by = $actor->getKey();
                $tag->save();
                $this->history->record($actor, 'categories.tag_updated', 'categories', 'Tag renamed', $tag, ['name']);
            }
        });
    }

    public function delete(User $actor, Tag $tag): void
    {
        $this->lifecycle->softDelete($actor, $tag, 'categories', 'this tag', '');
    }

    public function restore(User $actor, Tag $tag): void
    {
        $this->lifecycle->restore($actor, $tag, 'categories', 'this tag',
            beforeRestore: fn () => $this->name($actor, (string) $tag->name, (string) $tag->getKey()));
    }

    public function forceDelete(User $actor, Tag $tag): void
    {
        $this->lifecycle->forceDelete($actor, $tag, 'categories', 'this tag');
    }

    private function name(User $owner, string $name, ?string $except): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 60 || str_contains($name, ',')) {
            throw new FinanceRuleViolation('Enter a tag name of up to 60 characters, without commas.', 'name');
        }
        $taken = Tag::query()->ownedBy($owner)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($except, fn ($q) => $q->whereKeyNot($except))->exists();
        if ($taken) {
            throw new FinanceRuleViolation('You already have a tag with this name.', 'name');
        }

        return $name;
    }
}
