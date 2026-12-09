<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 25: accounts — (ACC) bank and cash accounts (R-5). Only the last 4 digits of an account
 * number are stored.
 *
 * Deletion: Recycle Bin (class A).
 */
class Account extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'accounts';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'account_type',
        'bank_institution_id',
        'bank_account_subtype',
        'name',
        'account_number_last4',
        'opening_balance',
        'opening_balance_date',
        'status',
        'include_in_net_worth',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'opening_balance_date' => 'date',
            'current_balance' => 'decimal:2',
            'include_in_net_worth' => 'boolean',
        ];
    }

    /** @return BelongsTo<BankInstitution, $this> */
    public function bankInstitution(): BelongsTo
    {
        return $this->ownedBelongsTo(BankInstitution::class, 'bank_institution_id', __FUNCTION__);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
