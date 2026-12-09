<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 53: reminders — (REM) payment and custom reminders with overdue escalation (A1-07, I-8).
 * Timing NULL = inherit: reminder > user setting > system default (D-14).
 *
 * Deletion: Recycle Bin (class A).
 */
class Reminder extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'reminders';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'emi_installment_id',
        'subscription_charge_id',
        'loan_id',
        'card_id',
        'recurring_occurrence_id',
        'title',
        'amount_due',
        'due_date',
        'lead_days',
        'overdue_repeat_days',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount_due' => 'decimal:2',
            'due_date' => 'date',
            'lead_days' => 'integer',
            'overdue_repeat_days' => 'integer',
            'next_send_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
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

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->ownedBelongsTo(Loan::class, 'loan_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'card_id', __FUNCTION__);
    }

    /** @return BelongsTo<RecurringOccurrence, $this> */
    public function recurringOccurrence(): BelongsTo
    {
        return $this->ownedBelongsTo(RecurringOccurrence::class, 'recurring_occurrence_id', __FUNCTION__);
    }
}
