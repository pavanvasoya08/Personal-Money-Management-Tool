<?php

namespace App\Http\Middleware;

use App\Services\Security\SignInService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of an account that was deactivated, or removed, while signed in (in addition to the
 * session revocation done at deactivation), and drops a stale pending two-step sign-in.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->status !== 'active') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account is inactive. Contact your administrator.']);
        }

        if ($user !== null && $request->session()->has(SignInService::PENDING_KEY)) {
            $request->session()->forget(SignInService::PENDING_KEY);
        }

        return $next($request);
    }
}
