<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 50: notes — (NTE) private notes (MRD Part 20); body_html cleaned on save.
 *
 * Deletion: Recycle Bin (class A).
 */
class Note extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'notes';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'title',
        'body_html',
        'body_text',
        'note_category_id',
        'is_pinned',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
        ];
    }

    /** @return BelongsTo<NoteCategory, $this> */
    public function noteCategory(): BelongsTo
    {
        return $this->ownedBelongsTo(NoteCategory::class, 'note_category_id', __FUNCTION__);
    }

    /** @return HasMany<NoteLink, $this> */
    public function links(): HasMany
    {
        return $this->ownedHasMany(NoteLink::class, 'note_id');
    }

    /** Tag links carry user_id and the Recycle Bin batch columns; write them through the tagging service. */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables')
            ->withPivot(['user_id', 'deleted_at', 'deletion_batch_id'])
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
