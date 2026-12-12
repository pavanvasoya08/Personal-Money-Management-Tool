<?php

namespace App\Actions\Fortify;

use App\Services\Security\SignInOutcome;
use App\Services\Security\SignInService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Fortify login pipeline step that replaces AttemptToAuthenticate with PMM's sign-in rules (lockout, account
 * status, activation, email two-step code). Fortify's EnsureLoginIsNotThrottled runs before it and
 * PrepareAuthenticatedSession after it.
 */
class AttemptPmmSignIn
{
    public function __construct(private readonly SignInService $signIn, private readonly LoginRateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $request->validate([
            Fortify::username() => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $outcome = $this->signIn->attempt($request, (string) $request->input(Fortify::username()), (string) $request->input('password'), $request->boolean('remember'));

        if ($outcome->status === SignInOutcome::CODE_REQUIRED) {
            $this->limiter->clear($request);

            return redirect()->route('two-factor.email');
        }

        if ($outcome->status !== SignInOutcome::AUTHENTICATED) {
            $this->limiter->increment($request);

            throw ValidationException::withMessages([
                Fortify::username() => [$outcome->message($outcome->user?->settings?->timezone)],
            ])->errorBag('default');
        }

        $this->signIn->complete($request, $outcome->user, $request->boolean('remember'));

        return $next($request);
    }
}
