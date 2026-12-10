<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 44: reconciliations — manual comparison with a statement (MRD Part 15); Recycle Bin only
 * while in progress.
 *
 * Deletion: Recycle Bin (class A).
 */
class Reconciliation extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'reconciliations';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'account_id',
        'card_id',
        'statement_date',
        'statement_closing_balance',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'statement_date' => 'date',
            'statement_closing_balance' => 'decimal:2',
            'cleared_balance' => 'decimal:2',
            'difference' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'account_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'card_id', __FUNCTION__);
    }

    /** @return HasMany<ReconciliationItem, $this> */
    public function items(): HasMany
    {
        return $this->ownedHasMany(ReconciliationItem::class, 'reconciliation_id');
    }
}
