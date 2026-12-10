<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 21: bank_institutions — (BNK) a bank the user deals with.
 *
 * Deletion: Recycle Bin (class A).
 */
class BankInstitution extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'bank_institutions';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'branch',
        'ifsc_code',
        'notes',
    ];
}
