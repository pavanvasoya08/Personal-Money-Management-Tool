<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 17: login_histories — kept 2 years (D-02, I-5).
 *
 * Deletion: append-only history (class D).
 */
class LoginHistory extends Model
{
    use AppendOnly, BelongsToOwner, HasUlids;

    protected $table = 'login_histories';

    public const UPDATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.
}
