<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 38: obligation_payments — class B; links one transaction to the loan, EMI plan, installment
 * or subscription charge it creates or pays (partial payments).
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class ObligationPayment extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'obligation_payments';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'transaction_id',
        'purpose',
        'loan_id',
        'emi_id',
        'emi_installment_id',
        'subscription_charge_id',
        'amount_applied',
        'principal_part',
        'interest_part',
        'fee_part',
    ];

    protected function casts(): array
    {
        return [
            'amount_applied' => 'decimal:2',
            'principal_part' => 'decimal:2',
            'interest_part' => 'decimal:2',
            'fee_part' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->ownedBelongsTo(Transaction::class, 'transaction_id', __FUNCTION__);
    }

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->ownedBelongsTo(Loan::class, 'loan_id', __FUNCTION__);
    }

    /** @return BelongsTo<Emi, $this> */
    public function emi(): BelongsTo
    {
        return $this->ownedBelongsTo(Emi::class, 'emi_id', __FUNCTION__);
    }

    /** @return BelongsTo<EmiInstallment, $this> */
    public function emiInstallment(): BelongsTo
    {
        return $this->ownedBelongsTo(EmiInstallment::class, 'emi_installment_id', __FUNCTION__);
    }

    /** @return BelongsTo<SubscriptionCharge, $this> */
    public function subscriptionCharge(): BelongsTo
    {
        return $this->ownedBelongsTo(SubscriptionCharge::class, 'subscription_charge_id', __FUNCTION__);
    }
}
