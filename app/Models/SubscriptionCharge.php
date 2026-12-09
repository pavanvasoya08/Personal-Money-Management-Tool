<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 31: subscription_charges — class B; one row per billing cycle. amount_due is copied when
 * the cycle opens.
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class SubscriptionCharge extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'subscription_charges';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'subscription_id',
        'period_start',
        'period_end',
        'amount_due',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'amount_due' => 'decimal:2',
            'amount_paid' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->ownedBelongsTo(Subscription::class, 'subscription_id', __FUNCTION__);
    }

    /** @return HasMany<ObligationPayment, $this> */
    public function payments(): HasMany
    {
        return $this->ownedHasMany(ObligationPayment::class, 'subscription_charge_id');
    }
}
