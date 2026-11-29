<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        // Keep local HTTP development working; every HTTPS session is secure.
        config(['session.secure' => $request->isSecure() || (bool) config('session.secure')]);
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if (!app()->environment('local', 'testing') && !app(\Illuminate\Foundation\Vite::class)->isRunningHot()) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'", "base-uri 'self'", "object-src 'none'",
                "frame-ancestors 'none'", "form-action 'self'", "script-src 'self'",
                "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com",
                "font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com",
                "img-src 'self' data: blob: https:", "connect-src 'self'", "frame-src 'none'",
            ]));
        }
        if ($request->is('api/*', 'login', 'verify-2fa', 'dashboard', 'dashboard/*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        $response->headers->remove('X-Powered-By');
        header_remove('X-Powered-By');
        return $response;
    }
}
