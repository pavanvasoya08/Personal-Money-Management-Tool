<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 14: user_devices — a new device triggers a security email.
 *
 * Deletion: no Recycle Bin (class C).
 */
class UserDevice extends Model
{
    use BelongsToOwner, HasUlids;

    protected $table = 'user_devices';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'device_hash',
        'browser',
        'platform',
        'first_seen_at',
        'last_seen_at',
        'last_ip',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
