<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table 60: help_media — class E; Help screenshots (PNG, JPEG, WebP); detached, never deleted.
 *
 * Deletion: configuration/content (class E).
 */
class HelpMedia extends Model
{
    use HasUlids;

    protected $table = 'help_media';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'help_article_id',
        'alt_text',
        'storage_path',
        'mime_type',
        'size_bytes',
        'sha256',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<HelpArticle, $this> */
    public function helpArticle(): BelongsTo
    {
        return $this->belongsTo(HelpArticle::class, 'help_article_id');
    }
}
