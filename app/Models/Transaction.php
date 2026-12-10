<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 34: transactions — (TXN) every movement of money. Exactly one source; transfers exactly one
 * destination.
 *
 * Deletion: Recycle Bin (class A).
 */
class Transaction extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'transactions';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'type',
        'status',
        'occurred_at',
        'amount',
        'source_account_id',
        'source_card_id',
        'funding_emi_id',
        'write_off_loan_id',
        'debit_card_id',
        'destination_account_id',
        'destination_card_id',
        'category_id',
        'is_split',
        'contact_id',
        'payment_method_id',
        'refund_of_transaction_id',
        'description',
        'notes',
        'recurring_occurrence_id',
        'duplicate_warning_overridden',
    ];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'occurred_at' => 'datetime',
            'amount' => 'decimal:2',
            'is_split' => 'boolean',
            'duplicate_warning_overridden' => 'boolean',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function sourceAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'source_account_id', __FUNCTION__);
    }

    /** @return BelongsTo<Account, $this> */
    public function destinationAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'destination_account_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function sourceCard(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'source_card_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function debitCard(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'debit_card_id', __FUNCTION__);
    }

    /** @return BelongsTo<Card, $this> */
    public function destinationCard(): BelongsTo
    {
        return $this->ownedBelongsTo(Card::class, 'destination_card_id', __FUNCTION__);
    }

    /** @return BelongsTo<Emi, $this> */
    public function fundingEmi(): BelongsTo
    {
        return $this->ownedBelongsTo(Emi::class, 'funding_emi_id', __FUNCTION__);
    }

    /** @return BelongsTo<Loan, $this> */
    public function writeOffLoan(): BelongsTo
    {
        return $this->ownedBelongsTo(Loan::class, 'write_off_loan_id', __FUNCTION__);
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

    /** @return BelongsTo<Transaction, $this> */
    public function refundOf(): BelongsTo
    {
        return $this->ownedBelongsTo(Transaction::class, 'refund_of_transaction_id', __FUNCTION__);
    }

    /** @return BelongsTo<RecurringOccurrence, $this> */
    public function recurringOccurrence(): BelongsTo
    {
        return $this->ownedBelongsTo(RecurringOccurrence::class, 'recurring_occurrence_id', __FUNCTION__);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return HasMany<Transaction, $this> */
    public function refunds(): HasMany
    {
        return $this->ownedHasMany(Transaction::class, 'refund_of_transaction_id');
    }

    /** @return HasMany<TransactionSplit, $this> */
    public function splits(): HasMany
    {
        return $this->ownedHasMany(TransactionSplit::class, 'transaction_id');
    }

    /** @return HasMany<ObligationPayment, $this> */
    public function obligationPayments(): HasMany
    {
        return $this->ownedHasMany(ObligationPayment::class, 'transaction_id');
    }

    /** Tag links carry user_id and the Recycle Bin batch columns; write them through the tagging service. */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables')
            ->withPivot(['user_id', 'deleted_at', 'deletion_batch_id'])
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
