<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\MailDeliveryService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorVerified
{
    public static function isTwoFactorActiveFor(User $user): bool
    {
        $owner = method_exists($user, 'getEffectiveOwner') ? $user->getEffectiveOwner() : null;
        return (bool) ($user->two_factor_enabled || ($owner && $owner->two_factor_enabled));
    }

    /**
     * RT-29 & SEC-09: Enforce 2FA verification on the very first request, including when a
     * session is reconstructed silently via Laravel's remember-me cookie after session expiry.
     */
    public static function enforce(Request $request): ?Response
    {
        if ($request->is('2fa*') || $request->is('logout')) {
            return null;
        }

        $user = Auth::user();
        if (!$user) {
            return null;
        }

        // If 2FA is currently disabled for the account/workspace, clear any stale pending state and allow access
        if (!self::isTwoFactorActiveFor($user)) {
            session()->forget(['pending_2fa_user_id', 'pending_2fa_source', 'two_factor_pending_user_id']);
            return null;
        }

        $pending2faUserId = session('pending_2fa_user_id') ?: session('two_factor_pending_user_id');
        $isPendingExplicit = $pending2faUserId && (int) $pending2faUserId === (int) $user->id;

        $isUnverifiedRememberSession = Auth::viaRemember()
            && self::isTwoFactorActiveFor($user)
            && (int) session('two_factor_verified_user_id') !== (int) $user->id;

        if ($isUnverifiedRememberSession) {
            $source = ($request->is('hris*') || $user->role === 'karyawan') ? 'hris' : 'web';
            session([
                'pending_2fa_user_id' => $user->id,
                'pending_2fa_source' => $source,
            ]);

            $hasValidOtp = !empty($user->two_factor_code)
                && $user->two_factor_expires_at
                && !$user->two_factor_expires_at->isPast();

            if (!$hasValidOtp && cache()->add('2fa-remember-otp:' . $user->id, true, now()->addSeconds(60))) {
                $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $user->two_factor_code = Hash::make($otp);
                $user->two_factor_expires_at = now()->addMinutes(10);
                $user->save();

                if (!empty($user->email)) {
                    try {
                        MailDeliveryService::send(
                            $user->email,
                            $user->name,
                            'Kode Verifikasi 2FA PENAPICT: ' . $otp,
                            "<h3>Kode Verifikasi 2 Langkah</h3><p>Sesi baru memerlukan verifikasi 2 langkah ({$user->role}). Gunakan kode berikut:</p><h1 style='letter-spacing:6px;'>{$otp}</h1><p>Kode berlaku 10 menit. Jangan bagikan ke siapa pun.</p>"
                        );
                    } catch (\Throwable $e) {
                        Log::warning('2FA remember-me OTP email failed: ' . $e->getMessage());
                    }
                }
            }
        }

        if ($isPendingExplicit || $isUnverifiedRememberSession) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'two_factor_required' => true,
                    'redirect' => '/2fa/verify',
                    'message' => 'Selesaikan verifikasi 2 langkah (2FA) terlebih dahulu.',
                    'error' => 'Verifikasi 2FA diperlukan sebelum mengakses fitur ini.',
                ], 401);
            }

            return redirect('/2fa/verify');
        }

        return null;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($blocked = self::enforce($request)) {
            return $blocked;
        }

        return $next($request);
    }
}
