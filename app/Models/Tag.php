<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 24: tags — labels for transactions and notes; never affect totals.
 *
 * Deletion: Recycle Bin (class A).
 */
class Tag extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'tags';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'color_token',
    ];

    /** @return HasMany<Taggable, $this> */
    public function taggables(): HasMany
    {
        return $this->ownedHasMany(Taggable::class, 'tag_id');
    }
}
