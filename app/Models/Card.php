<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 26: cards — (CRD) debit, credit and prepaid cards. No full number, CVV, PIN or expiry date
 * (D-04, I-3).
 *
 * Deletion: Recycle Bin (class A).
 */
class Card extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'cards';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'card_type',
        'name',
        'issuer_bank_institution_id',
        'network',
        'card_last4',
        'linked_account_id',
        'credit_limit',
        'opening_outstanding',
        'opening_outstanding_date',
        'statement_day',
        'payment_due_day',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'opening_outstanding' => 'decimal:2',
            'opening_outstanding_date' => 'date',
            'statement_day' => 'integer',
            'payment_due_day' => 'integer',
            'current_outstanding' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<BankInstitution, $this> */
    public function issuerBankInstitution(): BelongsTo
    {
        return $this->ownedBelongsTo(BankInstitution::class, 'issuer_bank_institution_id', __FUNCTION__);
    }

    /** @return BelongsTo<Account, $this> */
    public function linkedAccount(): BelongsTo
    {
        return $this->ownedBelongsTo(Account::class, 'linked_account_id', __FUNCTION__);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
