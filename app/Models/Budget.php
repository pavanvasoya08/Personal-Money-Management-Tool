<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 39: budgets — (BDG) budget limits; repeats by default.
 *
 * Deletion: Recycle Bin (class A).
 */
class Budget extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'budgets';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'period_type',
        'start_date',
        'end_date',
        'repeats',
        'total_limit',
        'alert_threshold_percent',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'repeats' => 'boolean',
            'total_limit' => 'decimal:2',
            'alert_threshold_percent' => 'integer',
        ];
    }

    /** @return HasMany<BudgetLine, $this> */
    public function lines(): HasMany
    {
        return $this->ownedHasMany(BudgetLine::class, 'budget_id');
    }

    /** @return HasMany<BudgetPeriodResult, $this> */
    public function periodResults(): HasMany
    {
        return $this->ownedHasMany(BudgetPeriodResult::class, 'budget_id');
    }
}
