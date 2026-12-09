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
 * Table 30: subscriptions — (SUB) subscriptions; category_id is the expense category used when a
 * charge is paid.
 *
 * Deletion: Recycle Bin (class A).
 */
class Subscription extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'subscriptions';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'contact_id',
        'amount',
        'billing_cycle',
        'cycle_days',
        'next_renewal_date',
        'category_id',
        'payment_account_id',
        'payment_card_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'cycle_days' => 'integer',
            'next_renewal_date' => 'date',
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->ownedBelongsTo(Contact::class, 'contact_id', __FUNCTION__);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->ownedBelongsTo(Category::class, 'category_id', __FUNCTION__);
    }

    /** @return BelongsTo<Account, $this> */
    public function paymentAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'payment_account_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function paymentCard(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'payment_card_id', __FUNCTION__);
    }

    /** @return HasMany<SubscriptionCharge, $this> */
    public function charges(): HasMany
    {
        return $this->ownedHasMany(SubscriptionCharge::class, 'subscription_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
