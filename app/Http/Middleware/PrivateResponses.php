<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 15 security headers for every web response:
 *
 * - Pages of a signed-in user are never stored by the browser or any cache (Cache-Control: no-store), so after
 *   sign-out the Back button or another person on the same browser cannot bring a financial page back, and the
 *   service worker never sees a cacheable private page.
 * - Signing out also tells the browser to clear this site's caches and storage (Clear-Site-Data), which removes
 *   the PWA's static cache too; nothing private is in it, but nothing of the session survives either.
 * - Pages may not be framed by other sites; the content type is never guessed; the full URL is not sent to
 *   other sites.
 *
 * Responses that set their own Cache-Control (file downloads, Help images, static assets) keep it.
 */
class PrivateResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        $wasSignedIn = $request->user() !== null;
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('Referrer-Policy', 'same-origin', false);

        $private = $wasSignedIn || $request->user() !== null;
        $ownCache = $headers->has('Cache-Control') && ! in_array(strtolower((string) $headers->get('Cache-Control')), ['no-cache, private', 'private, no-cache'], true);
        if ($private && ! $ownCache) {
            $headers->set('Cache-Control', 'no-store, private, max-age=0');
            $headers->set('Pragma', 'no-cache');
        }
        if ($wasSignedIn && $request->isMethod('POST') && $request->is('logout')) {
            $headers->set('Clear-Site-Data', '"cache", "storage"');
        }

        return $response;
    }
}
