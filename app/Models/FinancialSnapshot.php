<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 46: financial_snapshots — (SNP) class C; monthly only (A1-10); generated at 02:00 on the
 * 5th in the user's timezone (U-7). Unique per user and month (N-10).
 *
 * Deletion: no Recycle Bin (class C).
 */
class FinancialSnapshot extends Model
{
    use BelongsToOwner, HasUlids;

    protected $table = 'financial_snapshots';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'period_year',
        'period_month',
        'total_income',
        'total_expense',
        'net_savings',
        'total_assets',
        'total_liabilities',
        'net_worth',
        'figures',
        'calculation_rules_version',
        'source_fingerprint',
        'generated_by',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'version' => 'integer',
            'total_income' => 'decimal:2',
            'total_expense' => 'decimal:2',
            'net_savings' => 'decimal:2',
            'total_assets' => 'decimal:2',
            'total_liabilities' => 'decimal:2',
            'net_worth' => 'decimal:2',
            'figures' => 'array',
            'generated_at' => 'datetime',
        ];
    }
}
