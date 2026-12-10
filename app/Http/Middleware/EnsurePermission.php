<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard for a catalogue permission key: ->middleware('permission:transactions.view').
 * Checks the module-level permission only; the record-level ownership check stays in the Policy.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$keys): Response
    {
        $user = $request->user();

        abort_if($user === null, Response::HTTP_UNAUTHORIZED);

        foreach ($keys as $key) {
            abort_unless(Gate::forUser($user)->allows($key), Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
