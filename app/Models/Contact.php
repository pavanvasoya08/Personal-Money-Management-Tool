<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 22: contacts — (CON) payees and payers.
 *
 * Deletion: Recycle Bin (class A).
 */
class Contact extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'contacts';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'contact_type',
        'phone',
        'email',
        'notes',
    ];
}
