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
 * Table 27: loans — money lent (LND) or borrowed (BRW); each prefix its own per-user sequence.
 * Write-off: transactions.write_off_loan_id (D-09).
 *
 * Deletion: Recycle Bin (class A).
 */
class Loan extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'loans';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'direction',
        'contact_id',
        'principal',
        'interest_type',
        'interest_rate_annual',
        'interest_fixed_amount',
        'occurred_at',
        'due_date',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'principal' => 'decimal:2',
            'interest_rate_annual' => 'decimal:3',
            'interest_fixed_amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'due_date' => 'date',
            'outstanding_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->ownedBelongsTo(Contact::class, 'contact_id', __FUNCTION__);
    }

    /** @return HasMany<ObligationPayment, $this> */
    public function payments(): HasMany
    {
        return $this->ownedHasMany(ObligationPayment::class, 'loan_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
