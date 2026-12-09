<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 36: transaction_corrections — class D correction history (MRD Part 9); append-only; ids are
 * plain indexed columns. Redacted only through pmm_redact_* procedures (file 120). Kept 8 years.
 *
 * Deletion: append-only history (class D).
 */
class TransactionCorrection extends Model
{
    use AppendOnly, BelongsToOwner, HasUlids;

    protected $table = 'transaction_corrections';

    public const UPDATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.

    protected function casts(): array
    {
        return [
            'changed_fields' => 'array',
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }
}
