<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Fortify\PasswordRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\LoginHistoryRecorder;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

/**
 * Account activation: the user sets the first password from the single-use welcome link (72 hours). This
 * also verifies the email address. Nobody else ever sees or sets the password.
 */
class SetPasswordController extends Controller
{
    use PasswordRules;

    public function show(Request $request, string $token): View
    {
        $email = (string) $request->query('email', '');
        $user = User::query()->where('email', strtolower($email))->first();

        /** @var PasswordBroker $broker */
        $broker = Password::broker('invitations');
        if ($user === null || ! $broker->tokenExists($user, $token)) {
            return view('auth.link-expired');
        }

        return view('auth.set-password', ['token' => $token, 'email' => $user->email]);
    }

    public function store(Request $request, LoginHistoryRecorder $logins, ActivityLogger $activity): RedirectResponse|View
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => $this->passwordRules(),
        ]);

        $status = Password::broker('invitations')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($logins, $activity): void {
                DB::transaction(function () use ($user, $password, $logins, $activity): void {
                    $user->forceFill([
                        'password' => $password,
                        'email_verified_at' => $user->email_verified_at ?? now('UTC'),
                        'failed_login_count' => 0,
                        'locked_until' => null,
                    ])->save();
                    $logins->record('password_changed', $user);
                    $activity->log($user, 'password.set', 'security', 'Password set from the welcome email; account activated', $user, adminVisible: true);
                });
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return view('auth.link-expired');
        }

        return redirect()->route('login')->with('status', 'Your password is set. You can now sign in.');
    }
}
