<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 42: goals — (GOL) savings targets; a contribution sets money aside and is never an expense.
 *
 * Deletion: Recycle Bin (class A).
 */
class Goal extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'goals';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'target_amount',
        'target_date',
        'linked_account_id',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'target_date' => 'date',
            'saved_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function linkedAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'linked_account_id', __FUNCTION__);
    }

    /** @return HasMany<GoalContribution, $this> */
    public function contributions(): HasMany
    {
        return $this->ownedHasMany(GoalContribution::class, 'goal_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
