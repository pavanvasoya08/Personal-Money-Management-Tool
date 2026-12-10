<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 63: notification_dispatches — class D; one row per non-reminder notification delivery on
 * one channel. Never stores amounts, titles, bodies, addresses, codes, tokens or secrets. Deleted 1
 * year after created_at (U-4).
 *
 * Deletion: append-only history (class D).
 */
class NotificationDispatch extends Model
{
    use AppendOnly, BelongsToOwner, HasUlids;

    protected $table = 'notification_dispatches';

    public const UPDATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.

    protected function casts(): array
    {
        return [
            'dispatched_at' => 'datetime',
        ];
    }
}
