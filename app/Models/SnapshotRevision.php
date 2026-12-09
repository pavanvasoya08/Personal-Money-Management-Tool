<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 47: snapshot_revisions — class D; append-only record of recalculations and D-20 line
 * removals. Kept 8 years.
 *
 * Deletion: append-only history (class D).
 */
class SnapshotRevision extends Model
{
    use AppendOnly, BelongsToOwner, HasUlids;

    protected $table = 'snapshot_revisions';

    public const UPDATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.

    protected function casts(): array
    {
        return [
            'from_version' => 'integer',
            'to_version' => 'integer',
            'previous_figures' => 'array',
        ];
    }
}
