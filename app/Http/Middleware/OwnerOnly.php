<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OwnerOnly
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($blocked = EnsureTwoFactorVerified::enforce($request)) {
            return $blocked;
        }

        $user = auth()->user();

        if (!$user || !$user->hasOwnerAccess()) {
            if ($request->expectsJson() || $request->is('api/*') || !$request->isMethod('GET')) {
                return response()->json([
                    'success' => false,
                    'error' => 'Akses dibatasi hanya untuk Owner.'
                ], 403);
            }

            if ($user && $user->isProduction()) {
                return redirect('/stock')->with('error', 'Akses dibatasi hanya untuk Owner.');
            }

            if ($user && $user->isFinance()) {
                return redirect('/finance')->with('error', 'Akses dibatasi hanya untuk Owner.');
            }

            if ($user && !$user->isAdminCs()) {
                return redirect('/hris')->with('error', 'Akses dibatasi hanya untuk Owner.');
            }

            return redirect('/dashboard')->with('error', 'Akses dibatasi hanya untuk Owner.');
        }

        return $next($request);
    }
}
