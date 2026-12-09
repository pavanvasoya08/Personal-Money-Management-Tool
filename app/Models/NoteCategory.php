<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 49: note_categories — note folders.
 *
 * Deletion: Recycle Bin (class A).
 */
class NoteCategory extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'note_categories';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
    ];
}
