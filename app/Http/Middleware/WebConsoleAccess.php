<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WebConsoleAccess
{
    /**
     * Restrict main web console to Owner, Admin CS, and Divisi Produksi.
     * HRIS-only employee accounts are redirected to /hris.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if (!$user) {
            return redirect('/');
        }

        $allowed = $user->isOwner() || $user->isAdminCs() || $user->isProduction();
        if (!$allowed) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'error' => 'Akun karyawan hanya memiliki akses ke aplikasi absensi (/hris).'
                ], 403);
            }

            return redirect('/hris');
        }

        return $next($request);
    }
}
