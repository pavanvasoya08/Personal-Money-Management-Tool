<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 19: audit_logs (AUD, global) — the protected system record; kept 8 years (D-02). metadata
 * holds non-financial context only.
 *
 * Deletion: append-only history (class D).
 */
class AuditLog extends Model
{
    use AppendOnly, HasUlids;

    protected $table = 'audit_logs';

    public const UPDATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'metadata' => 'array',
        ];
    }
}
