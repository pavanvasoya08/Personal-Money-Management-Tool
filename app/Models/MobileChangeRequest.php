<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 61: mobile_change_requests — D-01 self-service only; the confirmation link goes to the
 * registered email. Hash only. Deleted 30 days after retention_from (N-7).
 *
 * Deletion: no Recycle Bin (class C).
 */
class MobileChangeRequest extends Model
{
    use BelongsToOwner, HasUlids;

    protected $table = 'mobile_change_requests';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'new_mobile',
        'token_hash',
        'requested_by',
        'expires_at',
        'verified_at',
        'cancelled_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'retention_from' => 'datetime',
        ];
    }
}
