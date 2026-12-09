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
 * Table 28: emis — (EMI) EMI plans. disbursement_mode to_account / to_seller (D-07) / none (card
 * EMIs).
 *
 * Deletion: Recycle Bin (class A).
 */
class Emi extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'emis';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'lender_contact_id',
        'source',
        'disbursement_mode',
        'card_id',
        'principal',
        'interest_rate_annual',
        'tenure_months',
        'emi_amount',
        'first_due_date',
        'payment_account_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'principal' => 'decimal:2',
            'interest_rate_annual' => 'decimal:3',
            'tenure_months' => 'integer',
            'emi_amount' => 'decimal:2',
            'first_due_date' => 'date',
            'outstanding_principal' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function lenderContact(): BelongsTo
    {
        return $this->ownedBelongsTo(Contact::class, 'lender_contact_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'card_id', __FUNCTION__);
    }

    /** @return BelongsTo<Account, $this> */
    public function paymentAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'payment_account_id', __FUNCTION__);
    }

    /** @return HasMany<EmiInstallment, $this> */
    public function installments(): HasMany
    {
        return $this->ownedHasMany(EmiInstallment::class, 'emi_id');
    }

    /** @return HasMany<ObligationPayment, $this> */
    public function payments(): HasMany
    {
        return $this->ownedHasMany(ObligationPayment::class, 'emi_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
