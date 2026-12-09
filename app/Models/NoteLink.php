<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 51: note_links — class B; polymorphic links; target ownership checked by the service.
 *
 * Deletion: Recycle Bin with its parent (class B).
 */
class NoteLink extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'note_links';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'note_id',
        'linkable_type',
        'linkable_id',
    ];

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->ownedBelongsTo(Note::class, 'note_id', __FUNCTION__);
    }
}
