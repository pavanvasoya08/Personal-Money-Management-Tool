<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table 58: help_articles — class E; draft / published / unpublished, never deleted (A1-11).
 * required_permission_key NULL = visible to every signed-in user.
 *
 * Deletion: configuration/content (class E).
 */
class HelpArticle extends Model
{
    use HasUlids;

    protected $table = 'help_articles';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'help_category_id',
        'title',
        'slug',
        'summary',
        'body_html',
        'body_text',
        'required_permission_key',
        'status',
        'published_at',
        'content_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'content_updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<HelpCategory, $this> */
    public function helpCategory(): BelongsTo
    {
        return $this->belongsTo(HelpCategory::class, 'help_category_id');
    }

    /** @return HasMany<HelpMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(HelpMedia::class, 'help_article_id');
    }

    /** Related guides (help_article_links). */
    public function relatedArticles(): BelongsToMany
    {
        return $this->belongsToMany(HelpArticle::class, 'help_article_links', 'help_article_id', 'related_article_id')->withTimestamps();
    }
}
