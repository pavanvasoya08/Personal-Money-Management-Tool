<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Table 48: what_if_scenarios — saved simulator inputs and results; no foreign key to any financial
 * table (MRD Part 19).
 *
 * Deletion: Recycle Bin (class A).
 */
class WhatIfScenario extends Model
{
    use BelongsToOwner, HasUlids, SoftDeletes;

    protected $table = 'what_if_scenarios';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'baseline',
        'assumptions',
        'results',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'baseline' => 'array',
            'assumptions' => 'array',
            'results' => 'array',
            'last_run_at' => 'datetime',
        ];
    }
}
