<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Notifications\Account\SecurityNotice;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Two-step verification by email code (R-4; Matrix, Password and security: the user turns it on or off).
 * Turning it on is confirmed with a code (purpose two_factor_setup); after a Super Admin reset (D-06) the
 * same setup happens at the next sign-in.
 */
final class TwoFactorSettings
{
    public function __construct(private readonly ActivityLogger $activity, private readonly AuditLogger $audit) {}

    public function enable(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill(['two_factor_enabled_at' => now('UTC'), 'two_factor_reset_required' => false])->save();
            $this->activity->log($user, 'security.two_factor_enabled', 'security', 'Two-step verification turned on', $user, adminVisible: true);
            $this->audit->log('user.two_factor_enabled', $user, $user, 'security');
        });

        $user->notify(new SecurityNotice('two_factor_enabled'));
    }

    public function disable(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill(['two_factor_enabled_at' => null, 'two_factor_reset_required' => false])->save();
            $this->activity->log($user, 'security.two_factor_disabled', 'security', 'Two-step verification turned off', $user, adminVisible: true);
            $this->audit->log('user.two_factor_disabled', $user, $user, 'security');
        });

        $user->notify(new SecurityNotice('two_factor_disabled'));
    }
}
