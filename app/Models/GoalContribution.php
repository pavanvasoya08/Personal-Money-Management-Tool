<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 43: goal_contributions — class B; contributions and withdrawals.
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class GoalContribution extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'goal_contributions';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'goal_id',
        'direction',
        'amount',
        'occurred_at',
        'transaction_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Goal, $this> */
    public function goal(): BelongsTo
    {
        return $this->ownedBelongsTo(Goal::class, 'goal_id', __FUNCTION__);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->ownedBelongsTo(Transaction::class, 'transaction_id', __FUNCTION__);
    }
}
