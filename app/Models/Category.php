<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 23: categories — income and expense categories, one level of subcategory. system_key marks
 * the five system categories posted to by the Calculation Rules.
 *
 * Deletion: Recycle Bin (class A).
 */
class Category extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'categories';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'parent_id',
        'name',
        'kind',
        'icon',
        'color_token',
        'is_archived',
        'sort_order',
        'system_key',
    ];

    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->ownedBelongsTo(Category::class, 'parent_id', __FUNCTION__);
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->ownedHasMany(Category::class, 'parent_id');
    }
}
