<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Notifications\Account\SecurityNotice;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\LoginHistoryRecorder;
use App\Services\Security\SessionRevoker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/** Self-service password change (Password and security). Other sessions are signed out; this one stays. */
class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordRules;

    public function __construct(private readonly SessionRevoker $sessions, private readonly LoginHistoryRecorder $logins, private readonly ActivityLogger $activity) {}

    /** @param  array<string, string>  $input */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => [...$this->passwordRules(), 'different:current_password'],
        ], [
            'current_password.current_password' => 'The current password is not correct.',
            'password.different' => 'Choose a password different from your current one.',
        ])->validateWithBag('updatePassword');

        DB::transaction(function () use ($user, $input): void {
            $user->forceFill(['password' => $input['password']])->save();
            $this->sessions->revoke($user, request()->session()->getId());
            $this->logins->record('password_changed', $user);
            $this->activity->log($user, 'password.changed', 'security', 'Password changed', $user, adminVisible: true);
        });

        // Keep this session valid after the password hash changed (AuthenticateSession compares it).
        request()->session()->put('password_hash_web', $user->getAuthPassword());

        $user->notify(new SecurityNotice('password_changed'));
    }
}
