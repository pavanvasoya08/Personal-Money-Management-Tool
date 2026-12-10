<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 40: budget_lines — class B; per-category limits.
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class BudgetLine extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'budget_lines';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'budget_id',
        'category_id',
        'limit_amount',
    ];

    protected function casts(): array
    {
        return [
            'limit_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->ownedBelongsTo(Budget::class, 'budget_id', __FUNCTION__);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->ownedBelongsTo(Category::class, 'category_id', __FUNCTION__);
    }
}
