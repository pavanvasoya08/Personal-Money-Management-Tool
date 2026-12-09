<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use Illuminate\Database\Eloquent\Model;

/**
 * Table 11: user_settings — one row per user; user_id is the primary key. Email defaults ON for
 * every account type (U-2, N-6); dashboard notifications are always on and have no column (D-12).
 *
 * Deletion: no Recycle Bin (class C).
 */
class UserSetting extends Model
{
    use BelongsToOwner;

    protected $table = 'user_settings';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'timezone',
        'language',
        'date_format',
        'reminder_lead_days',
        'overdue_repeat_days',
        'email_budget_alerts',
        'email_goal_achieved',
        'dashboard_preferences',
        'fy_start_month',
    ];

    protected function casts(): array
    {
        return [
            'fy_start_month' => 'integer',
            'reminder_lead_days' => 'integer',
            'overdue_repeat_days' => 'integer',
            'email_budget_alerts' => 'boolean',
            'email_goal_achieved' => 'boolean',
            'dashboard_preferences' => 'array',
        ];
    }
}
