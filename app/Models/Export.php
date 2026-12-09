<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 56: exports — class C; background exports (R-8); available exactly 24 hours from ready_at
 * (U-5).
 *
 * Deletion: no Recycle Bin (class C).
 */
class Export extends Model
{
    use BelongsToOwner, HasUlids;

    protected $table = 'exports';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'module',
        'report_type',
        'parameters',
        'format',
        'status',
        'ready_at',
        'storage_path',
        'size_bytes',
        'expires_at',
        'downloaded_at',
        'ready_notified_at',
        'file_deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'ready_at' => 'datetime',
            'size_bytes' => 'integer',
            'expires_at' => 'datetime',
            'downloaded_at' => 'datetime',
            'ready_notified_at' => 'datetime',
            'file_deleted_at' => 'datetime',
        ];
    }
}
