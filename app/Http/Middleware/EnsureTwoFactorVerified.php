<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            Auth::check() &&
            session('pending_2fa_user_id') &&
            (int) session('pending_2fa_user_id') === (int) Auth::id()
        ) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'two_factor_required' => true,
                    'redirect' => '/2fa/verify',
                    'message' => 'Selesaikan verifikasi 2 langkah (2FA) terlebih dahulu.',
                ], 401);
            }

            return redirect('/2fa/verify');
        }

        return $next($request);
    }
}
