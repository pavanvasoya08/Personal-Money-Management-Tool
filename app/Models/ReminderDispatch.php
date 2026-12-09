<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 54: reminder_dispatches — class D; one delivery of one reminder stage on one channel; no
 * amount, title or body. Deleted 1 year after sent_at (U-4).
 *
 * Deletion: append-only history (class D).
 */
class ReminderDispatch extends Model
{
    use AppendOnly, BelongsToOwner, HasUlids;

    protected $table = 'reminder_dispatches';

    public const UPDATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.

    protected function casts(): array
    {
        return [
            'sent_on' => 'date',
            'sent_at' => 'datetime',
        ];
    }
}
