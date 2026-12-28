<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);
        View::share('cspNonce', $nonce);

        $response = $next($request);

        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        // RT-29: Never let browser HTTP cache / bfcache serve authenticated HTML shells after logout/expiry
        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        $existingCc = strtolower(trim((string) $response->headers->get('Cache-Control', '')));
        $isDefaultCc = $existingCc === '' || $existingCc === 'no-cache, private' || $existingCc === 'private, no-cache';
        if (
            $request->isMethod('GET')
            && \Illuminate\Support\Facades\Auth::check()
            && !$response->isRedirection()
            && !$response instanceof \Illuminate\Http\JsonResponse
            && !$response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            && !$response instanceof \Symfony\Component\HttpFoundation\StreamedResponse
            && $isDefaultCc
            && !$response->headers->has('Content-Disposition')
            && !str_contains($contentType, 'text/csv')
            && !str_contains($contentType, 'text/calendar')
            && !str_contains($contentType, 'xml')
        ) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');

        if ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // SEC-03: Remove unsafe-inline from script-src by using cryptographic per-request nonce
        $csp = "default-src 'self'; "
            . "script-src 'self' 'nonce-{$nonce}' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://code.jquery.com https://unpkg.com https://challenges.cloudflare.com https://www.google.com https://www.gstatic.com; "
            . "script-src-attr 'unsafe-inline'; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net; "
            . "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com; "
            . "img-src 'self' data: blob: https:; "
            . "connect-src 'self' https://unpkg.com https://challenges.cloudflare.com; "
            . "frame-src 'self' https://challenges.cloudflare.com https://www.google.com; "
            . "frame-ancestors 'none'; "
            . "object-src 'none'; "
            . "base-uri 'self';";
        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }
}
