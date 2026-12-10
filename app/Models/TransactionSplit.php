<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 35: transaction_splits — class B; one row per category share; amounts add up to the parent
 * (checked by the service).
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class TransactionSplit extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'transaction_splits';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'transaction_id',
        'category_id',
        'amount',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->ownedBelongsTo(Transaction::class, 'transaction_id', __FUNCTION__);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->ownedBelongsTo(Category::class, 'category_id', __FUNCTION__);
    }
}
