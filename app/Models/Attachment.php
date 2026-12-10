<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 52: attachments — (ATT) files on a private disk, served only through an ownership-checked
 * route; standalone financial documents have no attachable target.
 *
 * Deletion: Recycle Bin (class A).
 */
class Attachment extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'attachments';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'is_financial_document',
        'document_type',
        'title',
        'original_filename',
        'storage_path',
        'mime_type',
        'size_bytes',
        'sha256',
        'document_date',
    ];

    protected function casts(): array
    {
        return [
            'is_financial_document' => 'boolean',
            'size_bytes' => 'integer',
            'document_date' => 'date',
        ];
    }
}
