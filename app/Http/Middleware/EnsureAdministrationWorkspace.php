<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The administration workspace is open only to the Super Admin and Admin accounts (U-8). Each
 * administrative action still needs its own permission key ('permission:admin.users.view').
 */
class EnsureAdministrationWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user === null, Response::HTTP_UNAUTHORIZED);
        abort_unless($user->user_type?->hasAdministrationWorkspace() ?? false, Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
