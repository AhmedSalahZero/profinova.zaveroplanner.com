<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the standard browser-protection headers to every page.
 *
 *   X-Content-Type-Options   the browser must trust the declared file type (stops "sniffing")
 *   X-Frame-Options          no other website may show FinVero inside a frame (click-jacking)
 *   Referrer-Policy          addresses of internal pages are not leaked to other sites
 *   Permissions-Policy       camera, microphone, location are switched off
 *   Strict-Transport-Security  only over https: the browser insists on https for a year
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
