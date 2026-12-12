<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Notifications\Account\SecurityNotice;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\LoginHistoryRecorder;
use App\Services\Security\SessionRevoker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Forgot-password reset (Fortify). The link proved control of the email, so a temporary lock is cleared and
 * the address counts as verified. Every session and remembered device is signed out.
 */
class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordRules;

    public function __construct(private readonly SessionRevoker $sessions, private readonly LoginHistoryRecorder $logins, private readonly ActivityLogger $activity) {}

    /** @param  array<string, string>  $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => $this->passwordRules()])->validate();

        DB::transaction(function () use ($user, $input): void {
            $user->forceFill([
                'password' => $input['password'],
                'failed_login_count' => 0,
                'locked_until' => null,
                'email_verified_at' => $user->email_verified_at ?? now('UTC'),
            ])->save();

            $this->sessions->revoke($user);
            $this->logins->record('password_reset', $user);
            $this->activity->log($user, 'password.reset', 'security', 'Password reset with an emailed link', $user, adminVisible: true);
        });

        $user->notify(new SecurityNotice('password_reset'));
    }
}
