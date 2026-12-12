<?php

namespace App\Services\Finance;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Income and expense categories, with one level of subcategories. Names are unique per (parent, kind) among
 * non-deleted categories. A category in use cannot be deleted; archive it instead (hidden from new entries,
 * kept on existing ones). The five system categories (SystemCategories) can be renamed but never archived,
 * moved, given another kind or deleted.
 */
final class CategoryManager
{
    use Masters;

    public const KINDS = ['expense' => 'Expense', 'income' => 'Income'];

    /** Colour tokens (names from the design system, never hex codes). */
    public const COLORS = ['primary' => 'Blue', 'income' => 'Green', 'expense' => 'Red', 'transfer' => 'Purple', 'obligation' => 'Orange', 'warning' => 'Amber', 'info' => 'Teal', 'muted' => 'Grey'];

    public const ICON_PATTERN = '/^icon-[a-z0-9-]{1,40}$/';

    public function __construct(private readonly FinanceHistory $history, private readonly RecordLifecycle $lifecycle) {}

    public function create(User $owner, array $data): Category
    {
        return DB::transaction(function () use ($owner, $data): Category {
            DB::table('users')->where('id', $owner->getKey())->lockForUpdate()->value('id');
            $attributes = $this->attributes($owner, $data, null);
            $this->assertUniqueName($owner, $attributes['name'], $attributes['parent_id'], $attributes['kind']);
            $category = Category::newForOwner($owner, $attributes);
            $category->created_by = $owner->getKey();
            $category->save();
            $this->history->record($owner, 'categories.created', 'categories', 'Category added', $category);

            return $category;
        });
    }

    public function update(User $actor, Category $category, array $data): Category
    {
        return DB::transaction(function () use ($actor, $category, $data): Category {
            DB::table('users')->where('id', $actor->getKey())->lockForUpdate()->value('id');
            $attributes = $this->attributes($actor, $data, $category);
            $this->assertUniqueName($actor, $attributes['name'], $attributes['parent_id'], $attributes['kind'], (string) $category->getKey());

            if ($attributes['kind'] !== $category->kind && $this->usedByTransactions($category, true)) {
                throw new FinanceRuleViolation('This category is used by transactions, so its type cannot change.', 'kind');
            }
            $changed = $this->changedFields($category->only(array_keys($attributes)), $attributes);
            $category->fill($attributes);
            $category->updated_by = $actor->getKey();
            $category->save();
            if ($changed !== []) {
                $this->history->record($actor, 'categories.updated', 'categories', 'Category updated', $category, $changed);
            }

            return $category;
        });
    }

    public function setArchived(User $actor, Category $category, bool $archived): void
    {
        DB::transaction(function () use ($actor, $category, $archived): void {
            if ($category->system_key !== null) {
                throw new FinanceRuleViolation('System categories are used by the calculation rules and cannot be archived.');
            }
            if ($category->is_archived === $archived) {
                return;
            }
            if (! $archived && $category->parent_id && Category::query()->ownedBy($actor)->whereKey($category->parent_id)->where('is_archived', true)->exists()) {
                throw new FinanceRuleViolation('Unarchive the parent category first.');
            }
            $category->forceFill(['is_archived' => $archived, 'updated_by' => $actor->getKey()])->save();
            if ($archived) {
                // Archiving a parent also hides its subcategories from new entries.
                Category::query()->ownedBy($actor)->where('parent_id', $category->getKey())->update(['is_archived' => true, 'updated_by' => $actor->getKey(), 'updated_at' => now('UTC')]);
            }
            $this->history->record($actor, $archived ? 'categories.archived' : 'categories.unarchived', 'categories', $archived ? 'Category archived' : 'Category unarchived', $category);
        });
    }

    public function delete(User $actor, Category $category): void
    {
        $this->assertNotSystem($category);
        $this->lifecycle->softDelete($actor, $category, 'categories', 'this category', 'Archive it instead: it stays on existing records and is hidden from new ones.');
    }

    public function restore(User $actor, Category $category): void
    {
        $this->lifecycle->restore($actor, $category, 'categories', 'this category', function () use ($actor, $category): void {
            if ($category->parent_id && ! Category::query()->ownedBy($actor)->whereKey($category->parent_id)->exists()) {
                throw new FinanceRuleViolation('Restore the parent category first.');
            }
            $this->assertUniqueName($actor, (string) $category->name, $category->parent_id, (string) $category->kind, (string) $category->getKey());
        });
    }

    public function forceDelete(User $actor, Category $category): void
    {
        $this->assertNotSystem($category);
        $this->lifecycle->forceDelete($actor, $category, 'categories', 'this category');
    }

    /** @return array<string, mixed> */
    private function attributes(User $owner, array $data, ?Category $existing): array
    {
        $system = $existing?->system_key !== null;
        $kind = $system ? (string) $existing->kind : (string) $data['kind'];
        $parentId = $system ? null : self::blankToNull($data['parent_id'] ?? null);

        if ($parentId !== null) {
            $parent = Category::query()->ownedBy($owner)->whereKey($parentId)->first();
            if ($parent === null || $parent->parent_id !== null || $parent->system_key !== null) {
                throw new FinanceRuleViolation('Choose a main category as the parent (subcategories go one level deep).', 'parent_id');
            }
            if ($existing && $parent->getKey() === $existing->getKey()) {
                throw new FinanceRuleViolation('A category cannot be its own parent.', 'parent_id');
            }
            if ($parent->kind !== $kind) {
                throw new FinanceRuleViolation('The parent must be a category of the same type.', 'parent_id');
            }
            if ($existing && Category::query()->ownedBy($owner)->where('parent_id', $existing->getKey())->exists()) {
                throw new FinanceRuleViolation('This category has subcategories, so it cannot become a subcategory itself.', 'parent_id');
            }
        }
        if ($existing && $kind !== $existing->kind && Category::withTrashed()->ownedBy($owner)->where('parent_id', $existing->getKey())->exists()) {
            throw new FinanceRuleViolation('This category has subcategories, so its type cannot change.', 'kind');
        }

        $icon = self::blankToNull($data['icon'] ?? null);
        $color = self::blankToNull($data['color_token'] ?? null);

        return [
            'name' => trim((string) $data['name']),
            'kind' => $kind,
            'parent_id' => $parentId,
            'icon' => $icon !== null && preg_match(self::ICON_PATTERN, $icon) ? $icon : null,
            'color_token' => $color !== null && array_key_exists($color, self::COLORS) ? $color : null,
            'sort_order' => (int) ($data['sort_order'] ?? ($existing?->sort_order ?? 0)),
        ];
    }

    private function assertUniqueName(User $owner, string $name, ?string $parentId, string $kind, ?string $exceptId = null): void
    {
        $taken = Category::query()->ownedBy($owner)->where('name', $name)->where('kind', $kind)
            ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
        if ($taken) {
            throw new FinanceRuleViolation('A category with this name already exists here.', 'name');
        }
    }

    private function usedByTransactions(Category $category, bool $includeDeleted): bool
    {
        return DB::table('transactions')->where('user_id', $category->user_id)->where('category_id', $category->getKey())
            ->when(! $includeDeleted, fn ($q) => $q->whereNull('deleted_at'))->exists();
    }

    private function assertNotSystem(Category $category): void
    {
        if ($category->system_key !== null) {
            throw new FinanceRuleViolation('System categories are used by the calculation rules and cannot be deleted. You can rename them.');
        }
    }
}
