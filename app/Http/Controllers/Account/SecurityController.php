<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Accounts\TwoFactorSettings;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\LoginHistoryRecorder;
use App\Services\Security\DeviceTracker;
use App\Services\Security\EmailOtpService;
use App\Services\Security\OtpResult;
use App\Services\Security\OtpThrottled;
use App\Services\Security\SessionRevoker;
use App\Support\AppSettings;
use App\Support\UserTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Password and security (Matrix 28): password change (Fortify PUT /user/password), two-step verification by
 * email code on or off (R-4), and active sessions — sign out one device or all others. Session identifiers
 * never reach the page: each session is addressed by a keyed hash.
 */
class SecurityController extends Controller
{
    private const SETUP_FLAG = 'pmm.two_factor.setup_started';

    public function __construct(
        private readonly EmailOtpService $codes,
        private readonly TwoFactorSettings $twoFactor,
        private readonly SessionRevoker $sessions,
        private readonly ActivityLogger $activity,
        private readonly LoginHistoryRecorder $logins,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $timezone = $user->settings?->timezone ?? config('pmm.default_user_timezone');
        $current = $request->session()->getId();

        $sessions = DB::table('sessions')->where('user_id', $user->getKey())->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => [
                'key' => $this->sessionKey($s->id),
                'current' => hash_equals($s->id, $current),
                'device' => trim((DeviceTracker::browser((string) $s->user_agent) ?? 'Unknown browser').' on '.(DeviceTracker::platform((string) $s->user_agent) ?? 'unknown device')),
                'ip' => $s->ip_address,
                'last' => UserTime::formatDateTime(now('UTC')->setTimestamp((int) $s->last_activity), $timezone),
                'mobile' => in_array(DeviceTracker::platform((string) $s->user_agent), ['Android', 'iPhone'], true),
            ]);

        return view('account.security', [
            'user' => $user,
            'sessions' => $sessions,
            'setupStarted' => $request->session()->get(self::SETUP_FLAG) === true && $user->two_factor_enabled_at === null,
            'otpLength' => AppSettings::int('otp.code_length'),
            'attemptsLeft' => $this->codes->attemptsLeft($user, 'two_factor_setup'),
        ]);
    }

    public function startTwoFactor(Request $request): RedirectResponse
    {
        try {
            $this->codes->issue($request->user(), 'two_factor_setup');
        } catch (OtpThrottled) {
            return back()->withErrors(['code' => 'You have reached the limit of new codes for now. Try again later.'], 'twoFactor');
        }
        $request->session()->put(self::SETUP_FLAG, true);

        return back()->with('toasts', [['title' => 'Code sent', 'message' => 'Enter the 6-digit code we emailed you to turn on two-step verification.', 'tone' => 'info']]);
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['code' => ['required', 'string', 'max:12']]);
        $user = $request->user();

        $result = $this->codes->verify($user, 'two_factor_setup', (string) $request->input('code'));
        if ($result !== OtpResult::Accepted) {
            if ($result === OtpResult::Wrong || $result === OtpResult::Exhausted) {
                $this->logins->record('two_factor_failed', $user, $request);
            }

            return back()->withErrors(['code' => $result === OtpResult::Wrong ? 'That code is not correct.' : 'This code can no longer be used. Send a new code.'], 'twoFactor');
        }

        $this->twoFactor->enable($user);
        $request->session()->forget(self::SETUP_FLAG);

        return back()->with('toasts', [['title' => 'Two-step verification is on']]);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactorOff', ['current_password' => ['required', 'string', 'current_password:web']], ['current_password.current_password' => 'The current password is not correct.']);

        $this->twoFactor->disable($request->user());

        return back()->with('toasts', [['title' => 'Two-step verification is off', 'tone' => 'warning']]);
    }

    public function destroySession(Request $request, string $key): RedirectResponse
    {
        $user = $request->user();
        $target = DB::table('sessions')->where('user_id', $user->getKey())->pluck('id')->first(fn ($id) => hash_equals($this->sessionKey($id), $key));

        abort_if($target === null, 404);
        if (hash_equals($target, $request->session()->getId())) {
            return back()->withErrors(['session' => 'Use Sign out to end the session you are using.']);
        }

        $this->sessions->revokeOne($user, $target);
        $this->activity->log($user, 'security.session_revoked', 'sessions', 'Signed out one device', $user, adminVisible: true);

        return back()->with('toasts', [['title' => 'Device signed out']]);
    }

    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        $request->validateWithBag('sessions', ['current_password' => ['required', 'string', 'current_password:web']], ['current_password.current_password' => 'The current password is not correct.']);
        $user = $request->user();

        $this->sessions->revoke($user, $request->session()->getId());
        $this->activity->log($user, 'security.sessions_revoked', 'sessions', 'Signed out all other devices', $user, adminVisible: true);

        return back()->with('toasts', [['title' => 'Other devices signed out']]);
    }

    private function sessionKey(string $sessionId): string
    {
        return substr(hash_hmac('sha256', $sessionId, (string) config('app.key')), 0, 32);
    }
}
