<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // RT-22: Trust only Cloudflare & Render/private proxy CIDRs rather than wildcard '*'
        $middleware->trustProxies(
            at: [
                '127.0.0.1',
                '::1',
                '10.0.0.0/8',
                '172.16.0.0/12',
                '192.168.0.0/16',
                '173.245.48.0/20',
                '103.21.244.0/22',
                '103.22.200.0/22',
                '103.31.4.0/22',
                '141.101.64.0/18',
                '108.162.192.0/18',
                '190.93.240.0/20',
                '188.114.96.0/20',
                '197.234.240.0/22',
                '198.41.128.0/17',
                '162.158.0.0/15',
                '104.16.0.0/13',
                '104.24.0.0/14',
                '172.64.0.0/13',
                '131.0.72.0/22',
                '2400:cb00::/32',
                '2606:4700::/32',
                '2803:f800::/32',
                '2405:b500::/32',
                '2405:8100::/32',
                '2a06:98c0::/29',
                '2c0f:f248::/32',
            ],
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO
        );
        $middleware->append(\App\Http\Middleware\SecurityHeadersMiddleware::class);
        $middleware->alias([
            'owner_only' => \App\Http\Middleware\OwnerOnly::class,
            'web_console' => \App\Http\Middleware\WebConsoleAccess::class,
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'two_factor_verified' => \App\Http\Middleware\EnsureTwoFactorVerified::class,
        ]);
        // RT-29: Guarantee 2FA & session checks always run strictly after session/auth on first request
        $middleware->appendToPriorityList(
            \Illuminate\Auth\Middleware\Authenticate::class,
            \App\Http\Middleware\EnsureTwoFactorVerified::class
        );
        $middleware->appendToPriorityList(
            \App\Http\Middleware\EnsureTwoFactorVerified::class,
            \App\Http\Middleware\WebConsoleAccess::class
        );
        $middleware->appendToPriorityList(
            \App\Http\Middleware\WebConsoleAccess::class,
            \App\Http\Middleware\RoleMiddleware::class
        );
        $middleware->appendToPriorityList(
            \App\Http\Middleware\RoleMiddleware::class,
            \App\Http\Middleware\OwnerOnly::class
        );
        $middleware->validateCsrfTokens(except: [
            'api/public/wa/*',
            'api/simulator/chat',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, \Illuminate\Http\Request $request) {
            $msg = 'Sesi halaman telah diperbarui atau kedaluwarsa. Silakan muat ulang halaman (F5) lalu coba lagi.';
            if ($request->expectsJson() || $request->is('api/*') || $request->is('settings/*') || $request->is('book/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'error' => $msg,
                ], 419);
            }
            return redirect()->back()->withErrors(['email' => $msg]);
        });
    })->create();
