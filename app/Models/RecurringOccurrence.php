<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 33: recurring_occurrences — class B; unique (rule, due date) blocks duplicates even if the
 * scheduler runs twice. The transaction points back through transactions.recurring_occurrence_id.
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class RecurringOccurrence extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'recurring_occurrences';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'recurring_rule_id',
        'due_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
        ];
    }

    /** @return BelongsTo<RecurringRule, $this> */
    public function recurringRule(): BelongsTo
    {
        return $this->ownedBelongsTo(RecurringRule::class, 'recurring_rule_id', __FUNCTION__);
    }
}
