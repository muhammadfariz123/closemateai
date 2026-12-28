<?php

namespace App\Http\Middleware;

use App\Models\HrisEmployee;
use App\Models\TeamMember;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class WebConsoleAccess
{
    /**
     * Enforce:
     * 1. Active member check (immediate session revocation if deactivated)
     * 2. 8-hour idle timeout
     * 3. Restrict main web console from HRIS-only karyawan accounts
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if (!$user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
            }
            return redirect('/');
        }

        // 8-hour idle session timeout (SEC-09)
        $lastActivity = session('last_activity_at');
        if ($lastActivity && (time() - (int) $lastActivity) > 28800) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['success' => false, 'error' => 'Sesi kedaluwarsa karena tidak aktif selama 8 jam.'], 401);
            }
            return redirect('/')->withErrors(['email' => 'Sesi Anda berakhir karena tidak aktif selama 8 jam. Silakan login kembali.']);
        }
        // Enforce 2FA (including remember-me session restoration) before touching session activity or rendering views
        if ($blocked = EnsureTwoFactorVerified::enforce($request)) {
            return $blocked;
        }

        session(['last_activity_at' => time()]);

        // Immediate revocation if team member or employee was deactivated by Owner
        if (!$user->isOwner()) {
            $ownerId = $user->getEffectiveOwnerId();
            if (in_array($user->role, ['admin_cs', 'production', 'divisi_produksi', 'finance'])) {
                $member = TeamMember::where('user_id', $ownerId)
                    ->whereRaw('LOWER(email) = ?', [strtolower($user->email)])
                    ->first();
                if ($member && $member->status === 'inactive') {
                    Auth::logout();
                    $request->session()->invalidate();
                    if ($request->expectsJson() || $request->is('api/*')) {
                        return response()->json(['success' => false, 'error' => 'Akun Anda telah dinonaktifkan oleh Owner.'], 401);
                    }
                    return redirect('/')->withErrors(['email' => 'Akun Anda telah dinonaktifkan oleh Owner.']);
                }
            }

            $emp = HrisEmployee::where('auth_user_id', $user->id)->first();
            if ($emp && $emp->status === 'inactive') {
                Auth::logout();
                $request->session()->invalidate();
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['success' => false, 'error' => 'Akun Anda telah dinonaktifkan oleh Owner.'], 401);
                }
                return redirect('/')->withErrors(['email' => 'Akun Anda telah dinonaktifkan oleh Owner.']);
            }
        }

        $allowed = $user->isOwner() || $user->isAdminCs() || $user->isProduction() || $user->isFinance();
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
