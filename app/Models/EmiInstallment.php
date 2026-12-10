<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 29: emi_installments — class B; the schedule of an EMI plan, deleted and restored with it.
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class EmiInstallment extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'emi_installments';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'emi_id',
        'installment_no',
        'due_date',
        'principal_component',
        'interest_component',
        'amount_due',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'installment_no' => 'integer',
            'due_date' => 'date',
            'principal_component' => 'decimal:2',
            'interest_component' => 'decimal:2',
            'amount_due' => 'decimal:2',
            'amount_paid' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Emi, $this> */
    public function emi(): BelongsTo
    {
        return $this->ownedBelongsTo(Emi::class, 'emi_id', __FUNCTION__);
    }

    /** @return HasMany<ObligationPayment, $this> */
    public function payments(): HasMany
    {
        return $this->ownedHasMany(ObligationPayment::class, 'emi_installment_id');
    }
}
