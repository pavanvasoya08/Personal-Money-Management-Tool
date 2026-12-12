<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\HomeRedirect;
use App\Services\Accounts\TwoFactorSettings;
use App\Services\Logging\LoginHistoryRecorder;
use App\Services\Security\EmailOtpService;
use App\Services\Security\OtpResult;
use App\Services\Security\OtpThrottled;
use App\Services\Security\SignInService;
use App\Support\AppSettings;
use App\Support\Mask;
use App\Support\UserTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The email one-time code step of sign-in. Reached only with a pending sign-in in the session (correct
 * password, account active); the user is not authenticated until the code is accepted.
 */
class EmailCodeChallengeController extends Controller
{
    public function __construct(
        private readonly SignInService $signIn,
        private readonly EmailOtpService $codes,
        private readonly LoginHistoryRecorder $logins,
        private readonly TwoFactorSettings $twoFactor,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->signIn->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Sign in again.']);
        }
        $purpose = $this->signIn->pending($request)['purpose'];
        $timezone = $user->settings?->timezone ?? config('pmm.default_user_timezone');

        $resendsLeft = $this->codes->resendsLeft($user, $purpose);
        $availableAt = null;
        if ($resendsLeft === 0 && $this->codes->attemptsLeft($user, $purpose) === null) {
            $oldest = DB::table('email_otp_challenges')->where('user_id', $user->getKey())->where('purpose', $purpose)
                ->where('created_at', '>=', now('UTC')->subMinutes(AppSettings::int('otp.resend_window_minutes')))->min('created_at');
            $availableAt = $oldest ? UserTime::toLocal(CarbonImmutable::parse($oldest, 'UTC')->addMinutes(AppSettings::int('otp.resend_window_minutes')), $timezone)->format(UserTime::TIME_FORMAT) : null;
        }

        return view('auth.two-factor-email', [
            'setup' => $purpose === 'two_factor_setup',
            'maskedEmail' => Mask::email($user->email),
            'validity' => AppSettings::int('otp.validity_minutes'),
            'length' => AppSettings::int('otp.code_length'),
            'window' => AppSettings::int('otp.resend_window_minutes'),
            'attemptsLeft' => $this->codes->attemptsLeft($user, $purpose),
            'resendsLeft' => $resendsLeft,
            'availableAt' => $availableAt,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'Enter the 6-digit code.']);

        $user = $this->signIn->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Sign in again.']);
        }
        $pending = $this->signIn->pending($request);

        $result = $this->codes->verify($user, $pending['purpose'], (string) $request->input('code'));

        if ($result !== OtpResult::Accepted) {
            if ($result === OtpResult::Wrong || $result === OtpResult::Exhausted) {
                $this->logins->record('two_factor_failed', $user, $request);
            }

            return back()->withErrors(['code' => match ($result) {
                OtpResult::Wrong => 'That code is not correct.',
                OtpResult::Exhausted => 'This code can no longer be used after five wrong attempts. Your account is not locked — request a new code.',
                OtpResult::Expired => 'This code has expired. Request a new code.',
                default => 'There is no usable code. Request a new code.',
            }]);
        }

        if ($pending['purpose'] === 'two_factor_setup') {
            $this->twoFactor->enable($user);
        }

        $this->signIn->complete($request, $user, (bool) $pending['remember']);

        return redirect()->intended(HomeRedirect::for($user));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->signIn->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Sign in again.']);
        }

        try {
            $this->codes->issue($user, $this->signIn->pending($request)['purpose']);
        } catch (OtpThrottled) {
            return back()->withErrors(['code' => 'You have reached the limit of new codes for now.']);
        }

        return back()->with('status', 'A new code was sent. The previous code no longer works.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(SignInService::PENDING_KEY);
        $request->session()->regenerate();

        return redirect()->route('login');
    }
}
