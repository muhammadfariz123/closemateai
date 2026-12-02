<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MailDeliveryService;
use App\Services\StudioHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        User::ensurePenapictOwner();

        $email = strtolower(trim($credentials['email']));
        $ip = $request->ip() ?: 'unknown';
        $emailKey = 'login-fail-email:' . sha1($email);
        $ipKey = 'login-fail-ip:' . sha1($ip);

        if (RateLimiter::tooManyAttempts($emailKey, 5) || RateLimiter::tooManyAttempts($ipKey, 5)) {
            $seconds = max(RateLimiter::availableIn($emailKey), RateLimiter::availableIn($ipKey));
            $minutes = max(1, (int) ceil($seconds / 60));
            return back()->withErrors([
                'email' => "Terlalu banyak percobaan login gagal. Coba lagi dalam {$minutes} menit.",
            ])->withInput($request->only('email'));
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user && !empty($user->password) && Hash::check($credentials['password'], $user->password)) {
            // Allowlist check: penapict@gmail.com OR invited team member / HRIS employee
            if (!$user->isOwner() && empty($user->owner_id)) {
                RateLimiter::hit($emailKey, 900);
                RateLimiter::hit($ipKey, 900);
                return back()->withErrors([
                    'email' => 'Akses ditolak: Akun belum diundang oleh Owner (penapict@gmail.com).',
                ])->withInput($request->only('email'));
            }

            if ($inactiveMsg = $this->checkInactiveStatus($user, $email)) {
                return back()->withErrors(['email' => $inactiveMsg])->withInput($request->only('email'));
            }

            RateLimiter::clear($emailKey);
            RateLimiter::clear($ipKey);

            return $this->completeLogin($request, $user, 'password');
        }

        RateLimiter::hit($emailKey, 900);
        RateLimiter::hit($ipKey, 900);

        $attempts = max(RateLimiter::attempts($emailKey), RateLimiter::attempts($ipKey));
        $owner = User::whereRaw('LOWER(email) = ?', [User::OWNER_EMAIL])->first();
        if ($owner) {
            StudioHelper::logActivity(
                $owner->id,
                'login_failed',
                'Percobaan Login Gagal',
                "Percobaan login gagal untuk {$email} dari IP {$ip} (ke-{$attempts})",
                'fa-solid fa-triangle-exclamation',
                'orange',
                'User',
                $user ? (string) $user->id : null,
                $email
            );
        }

        if ($attempts >= 5 && $owner) {
            $alertCacheKey = 'login-alert-sent:' . sha1($email . '|' . $ip);
            if (!cache()->has($alertCacheKey)) {
                cache()->put($alertCacheKey, true, now()->addMinutes(15));
                try {
                    MailDeliveryService::send(
                        $owner->email,
                        $owner->name ?: 'Owner PENAPICT',
                        'Peringatan Keamanan: 5x Percobaan Login Gagal',
                        "<p>Terdeteksi 5 kali percobaan login gagal ke sistem PENAPICT.</p><ul><li>Email: " . e($email) . "</li><li>IP: " . e($ip) . "</li><li>Waktu: " . now('Asia/Jakarta')->format('d M Y H:i') . " WIB</li></ul>"
                    );
                } catch (\Throwable $e) {
                    // non-blocking
                }
            }
        }

        return back()->withErrors([
            'email' => 'Email atau password salah, atau akun belum didaftarkan oleh Owner.',
        ])->withInput($request->only('email'));
    }

    protected function checkInactiveStatus(User $user, string $email): ?string
    {
        if (!$user->isOwner() && $user->owner_id && $user->role !== 'karyawan') {
            $member = \App\Models\TeamMember::whereRaw('LOWER(email) = ?', [$email])
                ->where('user_id', $user->owner_id)
                ->first();
            if ($member && $member->status === 'inactive') {
                return 'Akun Anda saat ini sedang dinonaktifkan oleh Owner.';
            }
        }

        if ($user->role === 'karyawan') {
            $emp = \App\Models\HrisEmployee::where('auth_user_id', $user->id)
                ->orWhereRaw('LOWER(email) = ?', [$email])
                ->first();
            if ($emp && $emp->status === 'inactive') {
                return 'Akun karyawan Anda saat ini sedang dinonaktifkan oleh Owner.';
            }
        }

        return null;
    }

    protected function completeLogin(Request $request, User $user, string $method = 'password', string $source = 'web')
    {
        auth()->login($user, true);
        $request->session()->regenerate();
        session([
            'hris_user_id' => $user->id,
            'last_activity_at' => time(),
        ]);

        $emp = \App\Models\HrisEmployee::where('auth_user_id', $user->id)
            ->orWhereRaw('LOWER(email) = ?', [strtolower($user->email)])
            ->first();
        if ($emp) {
            session(['hris_active_emp_id' => $emp->id]);
        }

        $ownerId = $user->getEffectiveOwnerId();
        $ip = $request->ip() ?: '-';
        $ua = substr((string) $request->userAgent(), 0, 120);

        StudioHelper::logActivity(
            $ownerId,
            'login_success',
            'Login Berhasil',
            "{$user->name} ({$user->email}) masuk via {$method} dari IP {$ip}",
            'fa-solid fa-right-to-bracket',
            'green',
            'User',
            (string) $user->id,
            $user->name
        );

        // New device alert to Owner for non-automated browser sessions
        $deviceKey = 'known-device:' . sha1($user->id . '|' . $request->userAgent());
        if (!app()->runningUnitTests() && !cache()->has($deviceKey)) {
            cache()->put($deviceKey, true, now()->addDays(30));
            $owner = $user->getEffectiveOwner();
            if ($owner && $owner->email) {
                try {
                    MailDeliveryService::send(
                        $owner->email,
                        $owner->name ?: 'Owner PENAPICT',
                        'Notifikasi Login Perangkat Baru - ' . ($owner->business_name ?: 'PENAPICT'),
                        "<p>Akun <strong>" . e($user->name) . "</strong> (" . e($user->email) . ") baru saja login dari perangkat baru.</p><ul><li>Metode: " . e($method) . "</li><li>IP: " . e($ip) . "</li><li>Browser: " . e($ua) . "</li><li>Waktu: " . now('Asia/Jakarta')->format('d M Y H:i') . " WIB</li></ul>"
                    );
                } catch (\Throwable $e) {
                    // non-blocking
                }
            }
        }

        // Optional / Toggleable 2FA for Owner & Finance
        if ($user->two_factor_enabled && ($user->isOwner() || $user->isFinance())) {
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $user->two_factor_code = Hash::make($otp);
            $user->two_factor_expires_at = now()->addMinutes(10);
            $user->save();

            session(['pending_2fa_user_id' => $user->id, 'pending_2fa_source' => $source]);

            try {
                MailDeliveryService::send(
                    $user->email,
                    $user->name,
                    'Kode Verifikasi 2FA PENAPICT: ' . $otp,
                    "<h3>Kode Verifikasi 2 Langkah</h3><p>Gunakan kode berikut untuk masuk ke dashboard:</p><h1 style='letter-spacing:6px;'>{$otp}</h1><p>Kode berlaku 10 menit. Jangan bagikan ke siapa pun.</p>"
                );
            } catch (\Throwable $e) {
                \Log::error('2FA email failed: ' . $e->getMessage());
            }

            return redirect('/2fa/verify');
        }

        session()->forget(['pending_2fa_user_id', 'pending_2fa_source']);

        if ($source === 'hris' || $user->role === 'karyawan') {
            return redirect('/hris');
        }
        if ($user->isProduction()) {
            return redirect('/stock');
        }
        if ($user->isFinance()) {
            return redirect('/finance');
        }
        return redirect('/dashboard');
    }

    public function show2faForm()
    {
        $user = auth()->user();
        if (!$user || !session('pending_2fa_user_id')) {
            return redirect('/login');
        }
        return view('auth.two_factor', [
            'email' => $user->email,
        ]);
    }

    public function verify2fa(Request $request)
    {
        $request->validate([
            'code' => 'required|digits:6',
        ]);

        $user = auth()->user();
        if (!$user || (int) session('pending_2fa_user_id') !== (int) $user->id) {
            return redirect('/login');
        }

        if (empty($user->two_factor_code) || !$user->two_factor_expires_at || $user->two_factor_expires_at->isPast()) {
            return back()->withErrors(['code' => 'Kode verifikasi sudah kedaluwarsa. Klik kirim ulang.']);
        }

        if (!Hash::check($request->input('code'), $user->two_factor_code)) {
            return back()->withErrors(['code' => 'Kode verifikasi tidak valid.']);
        }

        $user->two_factor_code = null;
        $user->two_factor_expires_at = null;
        $user->save();

        $source = session('pending_2fa_source', 'web');
        session()->forget(['pending_2fa_user_id', 'pending_2fa_source']);

        if ($source === 'hris' || $user->role === 'karyawan') {
            return redirect('/hris');
        }
        if ($user->isProduction()) {
            return redirect('/stock');
        }
        if ($user->isFinance()) {
            return redirect('/finance');
        }
        return redirect('/dashboard');
    }

    public function resend2fa()
    {
        $user = auth()->user();
        if (!$user || !session('pending_2fa_user_id')) {
            return redirect('/login');
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->two_factor_code = Hash::make($otp);
        $user->two_factor_expires_at = now()->addMinutes(10);
        $user->save();

        try {
            MailDeliveryService::send(
                $user->email,
                $user->name,
                'Kode Verifikasi 2FA PENAPICT: ' . $otp,
                "<h3>Kode Verifikasi 2 Langkah Baru</h3><h1 style='letter-spacing:6px;'>{$otp}</h1><p>Berlaku 10 menit.</p>"
            );
        } catch (\Throwable $e) {
            \Log::error('2FA resend failed: ' . $e->getMessage());
        }

        return back()->with('status', 'Kode verifikasi baru telah dikirim ke email Anda.');
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($request->input('email')));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user && ($user->isOwner() || !empty($user->owner_id))) {
            $token = Str::random(64);
            $user->password_reset_token = hash('sha256', $token);
            $user->password_reset_expires_at = now()->addMinutes(60);
            $user->save();

            $resetUrl = url('/reset-password/' . $token);
            try {
                MailDeliveryService::send(
                    $user->email,
                    $user->name ?: 'User PENAPICT',
                    'Reset Password Akun ' . ($user->business_name ?: 'PENAPICT'),
                    "<p>Halo <strong>" . e($user->name) . "</strong>,</p><p>Kami menerima permintaan reset password untuk akun Anda. Klik tombol di bawah untuk membuat password baru (berlaku 60 menit):</p><p><a href='{$resetUrl}' style='display:inline-block;padding:10px 18px;background:#4472c4;color:#fff;text-decoration:none;border-radius:8px;font-weight:bold;'>Reset Password</a></p><p>Jika Anda tidak merasa meminta reset password, abaikan email ini.</p>"
                );
            } catch (\Throwable $e) {
                \Log::error('Forgot password mail failed: ' . $e->getMessage());
            }
        }

        // Anti-enumeration: identical message whether email exists or not
        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar di sistem, tautan reset password telah dikirim ke kotak masuk Anda.',
        ]);
    }

    public function register(Request $request)
    {
        return response()->json([
            'success' => false,
            'message' => 'Pendaftaran publik dinonaktifkan. Akun hanya dapat dibuat oleh Owner (penapict@gmail.com).'
        ], 403);
    }

    public function verifyEmail($id, $hash)
    {
        $user = User::findOrFail($id);

        if (sha1($user->email) !== $hash) {
            abort(403);
        }

        if (!$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        auth()->login($user);
        return redirect('/dashboard');
    }

    public function logout(Request $request)
    {
        $user = auth()->user();
        if ($user) {
            StudioHelper::logActivity(
                $user->getEffectiveOwnerId(),
                'logout',
                'Logout Sistem',
                "{$user->name} ({$user->email}) keluar dari sistem",
                'fa-solid fa-right-from-bracket',
                'gray',
                'User',
                (string) $user->id,
                $user->name
            );
        }

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }

    public function redirectToGoogle(Request $request)
    {
        if ($request->query('source') === 'hris') {
            session(['google_auth_source' => 'hris']);
        } else {
            session()->forget('google_auth_source');
        }
        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(Request $request)
    {
        $source = session('google_auth_source', 'web');
        session()->forget('google_auth_source');

        try {
            User::ensurePenapictOwner();

            $googleUser = Socialite::driver('google')->user();
            $googleEmail = strtolower(trim($googleUser->getEmail()));

            $user = User::whereRaw('LOWER(email) = ?', [$googleEmail])->first();

            if (!$user || (!$user->isOwner() && empty($user->owner_id))) {
                $msg = "Akun belum diundang: Email {$googleUser->getEmail()} tidak terdaftar. Hanya penapict@gmail.com atau akun undangan Owner yang dapat masuk.";
                if ($source === 'hris') {
                    return redirect('/hris?google_error=' . urlencode($msg));
                }
                return redirect('/')->withErrors(['google' => $msg]);
            }

            if ($inactiveMsg = $this->checkInactiveStatus($user, $googleEmail)) {
                if ($source === 'hris') {
                    return redirect('/hris?google_error=' . urlencode($inactiveMsg));
                }
                return redirect('/')->withErrors(['google' => $inactiveMsg]);
            }

            $user->google_id = $googleUser->getId();
            if (!$user->email_verified_at) {
                $user->email_verified_at = now();
            }
            $user->save();

            return $this->completeLogin($request, $user, 'google', $source);
        } catch (\Exception $e) {
            $msg = 'Gagal login menggunakan Google.';
            if ($source === 'hris') {
                return redirect('/hris?google_error=' . urlencode($msg));
            }
            return redirect('/')->withErrors(['google' => $msg]);
        }
    }

    /**
     * BUG-11: Unified WhatsApp / Fonnte connection status endpoint for all global headers.
     */
    public function waStatus(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['connected' => false, 'status' => 'disconnected', 'message' => 'Unauthenticated'], 401);
        }

        $owner = $user->getEffectiveOwner();
        $token = trim((string) ($owner->fonnte_token ?? ''));

        if ($token === '') {
            if ($owner->wa_status !== 'disconnected') {
                $owner->wa_status = 'disconnected';
                $owner->save();
            }
            return response()->json([
                'connected' => false,
                'status' => 'disconnected',
                'has_token' => false,
                'message' => 'Token Fonnte belum diatur',
            ]);
        }

        $cacheKey = 'wa-device-status:' . $owner->id;
        $forceRefresh = $request->boolean('refresh');
        if (!$forceRefresh && cache()->has($cacheKey)) {
            return response()->json(cache()->get($cacheKey));
        }

        $connected = ($owner->wa_status === 'connected');
        $deviceName = $owner->wa_number ?: '';
        $message = $connected ? 'WhatsApp Connected' : 'WhatsApp Disconnected';

        if (!app()->runningUnitTests()) {
            try {
                $res = Http::withHeaders(['Authorization' => $token])
                    ->timeout(3)
                    ->post('https://api.fonnte.com/device');
                if ($res->successful()) {
                    $json = $res->json();
                    $statusStr = strtolower((string) ($json['device_status'] ?? ($json['status'] ?? '')));
                    $connected = ($statusStr === 'connect' || $statusStr === 'connected' || ($json['device_status'] ?? '') === 'connect');
                    $deviceName = $json['device'] ?? ($json['name'] ?? $deviceName);
                    $owner->wa_status = $connected ? 'connected' : 'disconnected';
                    if ($deviceName) {
                        $owner->wa_number = $deviceName;
                    }
                    $owner->save();
                    $message = $connected ? 'WhatsApp Connected' : 'Device terputus / perlu scan QR';
                }
            } catch (\Throwable $e) {
                $connected = false;
                $message = 'Gagal memeriksa koneksi Fonnte';
            }
        }

        $payload = [
            'connected' => $connected,
            'status' => $connected ? 'connected' : 'disconnected',
            'has_token' => true,
            'device_name' => $deviceName,
            'message' => $message,
        ];
        cache()->put($cacheKey, $payload, now()->addSeconds(15));

        return response()->json($payload);
    }
}
