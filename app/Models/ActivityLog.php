<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 18: activity_logs (ACT, global) — kept 5 years (D-02).
 *
 * Deletion: append-only history (class D).
 */
class ActivityLog extends Model
{
    use AppendOnly, BelongsToOwner, HasUlids;

    protected $table = 'activity_logs';

    public const UPDATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'changes' => 'array',
            'is_admin_visible' => 'boolean',
        ];
    }
}
