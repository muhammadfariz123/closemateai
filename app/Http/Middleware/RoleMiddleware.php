<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Check authenticated user's role against allowed roles list.
     * Usage: middleware('role:owner,finance')
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = auth()->user();
        if (!$user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
            }
            return redirect('/');
        }

        $pending2faUserId = session('pending_2fa_user_id') ?: session('two_factor_pending_user_id');
        if ($pending2faUserId && (int) $pending2faUserId === (int) $user->id) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['success' => false, 'error' => 'Verifikasi 2FA diperlukan.'], 401);
            }
            return redirect('/2fa/verify');
        }

        $userRole = $user->getNormalizedRole();
        $hasAccess = in_array($userRole, $roles, true)
            || ($userRole === 'finance' && in_array('owner', $roles, true));

        if (!$hasAccess) {
            if ($request->expectsJson() || $request->is('api/*') || !$request->isMethod('GET')) {
                return response()->json([
                    'success' => false,
                    'error' => 'Akses ditolak: Role Anda tidak memiliki izin untuk fitur ini.'
                ], 403);
            }

            if ($userRole === 'karyawan') {
                return redirect('/hris');
            }
            if ($userRole === 'production') {
                return redirect('/stock')->with('error', 'Akses dibatasi sesuai peran Anda.');
            }
            if ($userRole === 'finance') {
                return redirect('/finance')->with('error', 'Akses dibatasi sesuai peran Anda.');
            }
            return redirect('/dashboard')->with('error', 'Akses dibatasi sesuai peran Anda.');
        }

        return $next($request);
    }
}
