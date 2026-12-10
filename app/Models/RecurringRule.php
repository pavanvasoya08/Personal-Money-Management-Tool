<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 32: recurring_rules — (REC) never posts a transaction by itself; each due date creates an
 * occurrence the user confirms (R-2).
 *
 * Deletion: Recycle Bin (class A).
 */
class RecurringRule extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'recurring_rules';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'txn_type',
        'amount',
        'source_account_id',
        'source_card_id',
        'destination_account_id',
        'destination_card_id',
        'category_id',
        'contact_id',
        'payment_method_id',
        'description',
        'frequency',
        'interval',
        'start_date',
        'end_date',
        'next_due_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'interval' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'next_due_date' => 'date',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function sourceAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'source_account_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function sourceCard(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'source_card_id', __FUNCTION__);
    }

    /** @return BelongsTo<Account, $this> */
    public function destinationAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'destination_account_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function destinationCard(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'destination_card_id', __FUNCTION__);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->ownedBelongsTo(Category::class, 'category_id', __FUNCTION__);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->ownedBelongsTo(Contact::class, 'contact_id', __FUNCTION__);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return HasMany<RecurringOccurrence, $this> */
    public function occurrences(): HasMany
    {
        return $this->ownedHasMany(RecurringOccurrence::class, 'recurring_rule_id');
    }
}
