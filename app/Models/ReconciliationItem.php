<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 45: reconciliation_items — class B; ticked transactions.
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class ReconciliationItem extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'reconciliation_items';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'reconciliation_id',
        'transaction_id',
        'is_cleared',
    ];

    protected function casts(): array
    {
        return [
            'is_cleared' => 'boolean',
        ];
    }

    /** @return BelongsTo<Reconciliation, $this> */
    public function reconciliation(): BelongsTo
    {
        return $this->ownedBelongsTo(Reconciliation::class, 'reconciliation_id', __FUNCTION__);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->ownedBelongsTo(Transaction::class, 'transaction_id', __FUNCTION__);
    }
}
