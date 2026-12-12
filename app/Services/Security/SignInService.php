<?php

namespace App\Services\Security;

use App\Models\User;
use App\Services\Logging\LoginHistoryRecorder;
use App\Support\AppSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The one common sign-in for every account type (A1-05).
 *
 * Order: unknown email → generic failure; temporary lock → refused without checking the password; wrong
 * password → failed_login_count + 1 and, at password.lock_after, a lock of password.lock_minutes; correct
 * password on an inactive or never-activated account → refused; correct password → two-step code when the
 * account uses it (or must set it up again after a D-06 reset), otherwise signed in.
 *
 * Until the code is verified the user is NOT authenticated: only a pending marker sits in the session, so no
 * protected route can be reached (incomplete sign-ins have no access).
 */
final class SignInService
{
    public const PENDING_KEY = 'pmm.auth.pending';

    public const PENDING_MINUTES = 15;

    public function __construct(
        private readonly LoginHistoryRecorder $logins,
        private readonly EmailOtpService $codes,
        private readonly DeviceTracker $devices,
    ) {}

    public function attempt(Request $request, string $email, string $password, bool $remember): SignInOutcome
    {
        $email = Str::lower(trim($email));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            Hash::check($password, '$2y$12$'.str_repeat('a', 53)); // similar timing for unknown accounts
            $this->logins->record('login_failed', null, $request, $email);

            return SignInOutcome::of(SignInOutcome::FAILED);
        }

        $now = CarbonImmutable::now('UTC');
        if ($user->locked_until !== null && $user->locked_until->greaterThan($now)) {
            $this->logins->record('login_failed', $user, $request);

            return SignInOutcome::of(SignInOutcome::LOCKED, $user, CarbonImmutable::instance($user->locked_until));
        }

        if (! Hash::check($password, $user->password)) {
            return $this->wrongPassword($user, $request, $now);
        }

        if ($user->failed_login_count > 0 || $user->locked_until !== null) {
            DB::table('users')->where('id', $user->getKey())->update(['failed_login_count' => 0, 'locked_until' => null]);
        }

        if ($user->status !== 'active') {
            $this->logins->record('login_failed', $user, $request);

            return SignInOutcome::of(SignInOutcome::INACTIVE, $user);
        }

        if ($user->email_verified_at === null) {
            $this->logins->record('login_failed', $user, $request);

            return SignInOutcome::of(SignInOutcome::NOT_ACTIVATED, $user);
        }

        if (Hash::needsRehash($user->password)) {
            DB::table('users')->where('id', $user->getKey())->update(['password' => Hash::make($password)]);
        }

        if ($this->needsCode($user)) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDING_KEY, [
                'user_id' => $user->getKey(),
                'remember' => $remember,
                'purpose' => $this->purposeFor($user),
                'expires_at' => $now->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
            ]);

            try {
                $this->codes->issue($user, $this->purposeFor($user));
            } catch (OtpThrottled) {
                // The limit also covers restarted sign-ins (N-9); the code screen shows when a new code is possible.
            }

            return SignInOutcome::of(SignInOutcome::CODE_REQUIRED, $user);
        }

        return SignInOutcome::of(SignInOutcome::AUTHENTICATED, $user);
    }

    /** Log the user in (after the password, or after the code) and record it. */
    public function complete(Request $request, User $user, bool $remember): void
    {
        $firstSignIn = $user->last_login_at === null;

        Auth::guard('web')->login($user, $remember);
        $request->session()->forget(self::PENDING_KEY);
        $request->session()->regenerate();

        DB::table('users')->where('id', $user->getKey())->update(['last_login_at' => now('UTC')]);
        $deviceId = $this->devices->seen($user, $request, $firstSignIn);
        $this->logins->record('login_success', $user, $request, null, $deviceId);
    }

    /** The user waiting for a code in this session, or null when nothing is pending or it has expired. */
    public function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING_KEY);
        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::PENDING_KEY);

            return null;
        }

        $user = User::query()->find($pending['user_id'] ?? null);

        return $user !== null && $user->status === 'active' ? $user : null;
    }

    /** @return array{user_id: string, remember: bool, purpose: string, expires_at: int}|null */
    public function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING_KEY);

        return is_array($pending) ? $pending : null;
    }

    public function needsCode(User $user): bool
    {
        return $user->two_factor_enabled_at !== null || $user->two_factor_reset_required;
    }

    public function purposeFor(User $user): string
    {
        return $user->two_factor_reset_required ? 'two_factor_setup' : 'sign_in';
    }

    private function wrongPassword(User $user, Request $request, CarbonImmutable $now): SignInOutcome
    {
        $lockAfter = max(1, AppSettings::int('password.lock_after'));

        $count = DB::transaction(function () use ($user): int {
            $row = DB::table('users')->where('id', $user->getKey())->lockForUpdate()->first(['failed_login_count']);
            $count = (int) $row->failed_login_count + 1;
            DB::table('users')->where('id', $user->getKey())->update(['failed_login_count' => $count]);

            return $count;
        });

        $this->logins->record('password_failed', $user, $request);

        if ($count >= $lockAfter) {
            $until = $now->addMinutes(max(1, AppSettings::int('password.lock_minutes')));
            DB::table('users')->where('id', $user->getKey())->update(['locked_until' => $until, 'failed_login_count' => 0]);
            $this->logins->record('locked', $user, $request);

            return SignInOutcome::of(SignInOutcome::LOCKED, $user, $until);
        }

        return SignInOutcome::of(SignInOutcome::FAILED, $user);
    }
}
