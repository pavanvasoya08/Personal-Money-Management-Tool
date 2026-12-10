<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table 57: help_categories — class E; hidden (is_visible = 0), never deleted.
 *
 * Deletion: configuration/content (class E).
 */
class HelpCategory extends Model
{
    use HasUlids;

    protected $table = 'help_categories';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'slug',
        'sort_order',
        'is_visible',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    /** @return HasMany<HelpArticle, $this> */
    public function articles(): HasMany
    {
        return $this->hasMany(HelpArticle::class, 'help_category_id');
    }
}
