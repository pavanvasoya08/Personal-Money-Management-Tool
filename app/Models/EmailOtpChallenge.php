<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 62: email_otp_challenges — R-4, U-3, N-5, N-9: email one-time codes. Only an HMAC-SHA256 of
 * the code is stored. Five wrong attempts invalidate the code; the account is not locked. Deleted
 * 30 days after retention_from (N-7).
 *
 * Deletion: no Recycle Bin (class C).
 */
class EmailOtpChallenge extends Model
{
    use BelongsToOwner, HasUlids;

    protected $table = 'email_otp_challenges';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'purpose',
        'code_hash',
        'expires_at',
        'attempts',
        'consumed_at',
        'invalidated_at',
        'invalidated_reason',
    ];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'attempts' => 'integer',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
            'retention_from' => 'datetime',
        ];
    }
}
