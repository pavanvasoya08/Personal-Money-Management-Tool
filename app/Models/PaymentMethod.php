<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 20: payment_methods — system list managed under Application Settings; not user financial
 * data. A method in use is deactivated, never deleted.
 *
 * Deletion: configuration/content (class E).
 */
class PaymentMethod extends Model
{
    use HasUlids;

    protected $table = 'payment_methods';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'code',
        'name',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
