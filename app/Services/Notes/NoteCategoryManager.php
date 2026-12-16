<?php

namespace App\Services\Notes;

use App\Models\NoteCategory;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use Illuminate\Support\Facades\DB;

/** Note categories (notes.*): a name unique among the user's non-deleted categories; in use → cannot be deleted. */
final class NoteCategoryManager
{
    public function __construct(private readonly FinanceHistory $history, private readonly RecordLifecycle $lifecycle) {}

    public function create(User $owner, string $name): NoteCategory
    {
        return DB::transaction(function () use ($owner, $name): NoteCategory {
            $category = NoteCategory::newForOwner($owner, ['name' => $this->name($owner, $name, null)]);
            $category->created_by = $owner->getKey();
            $category->save();
            $this->history->record($owner, 'notes.category_created', 'notes', 'Note category added', $category);

            return $category;
        });
    }

    public function rename(User $actor, NoteCategory $category, string $name): void
    {
        DB::transaction(function () use ($actor, $category, $name): void {
            $category->name = $this->name($actor, $name, (string) $category->getKey());
            if ($category->isDirty('name')) {
                $category->updated_by = $actor->getKey();
                $category->save();
                $this->history->record($actor, 'notes.category_updated', 'notes', 'Note category renamed', $category, ['name']);
            }
        });
    }

    public function delete(User $actor, NoteCategory $category): void
    {
        $this->lifecycle->softDelete($actor, $category, 'notes', 'this note category', 'Move those notes to another category first.');
    }

    public function restore(User $actor, NoteCategory $category): void
    {
        $this->lifecycle->restore($actor, $category, 'notes', 'this note category',
            beforeRestore: fn () => $this->name($actor, (string) $category->name, (string) $category->getKey()));
    }

    public function forceDelete(User $actor, NoteCategory $category): void
    {
        $this->lifecycle->forceDelete($actor, $category, 'notes', 'this note category');
    }

    private function name(User $owner, string $name, ?string $except): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 100) {
            throw new FinanceRuleViolation('Enter a category name of up to 100 characters.', 'name');
        }
        $taken = NoteCategory::query()->ownedBy($owner)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($except, fn ($q) => $q->whereKeyNot($except))->exists();
        if ($taken) {
            throw new FinanceRuleViolation('You already have a note category with this name.', 'name');
        }

        return $name;
    }
}
