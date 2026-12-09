<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table 41: budget_period_results — class C; budget history written when a period ends (MRD Part
 * 14). `lines` is the approved column name (a MariaDB keyword, always quoted).
 *
 * Deletion: no Recycle Bin (class C).
 */
class BudgetPeriodResult extends Model
{
    use BelongsToOwner, HasUlids;

    protected $table = 'budget_period_results';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'budget_id',
        'period_start',
        'period_end',
        'limit_total',
        'spent_total',
        'lines',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'limit_total' => 'decimal:2',
            'spent_total' => 'decimal:2',
            'lines' => 'array',
        ];
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->ownedBelongsTo(Budget::class, 'budget_id', __FUNCTION__);
    }
}
