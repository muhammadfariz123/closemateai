<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use App\Mail\VerifyVendorEmail;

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
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user && !empty($user->password) && Hash::check($credentials['password'], $user->password)) {
            if (($user->role === 'admin_cs' || $user->isProduction()) && $user->owner_id) {
                $member = \App\Models\TeamMember::whereRaw('LOWER(email) = ?', [$email])->where('user_id', $user->owner_id)->first();
                if ($member && $member->status === 'inactive') {
                    return back()->withErrors([
                        'email' => 'Akun Anda saat ini sedang dinonaktifkan oleh Owner.',
                    ])->withInput($request->only('email'));
                }
            }

            if ($user->role === 'karyawan') {
                $emp = \App\Models\HrisEmployee::where('auth_user_id', $user->id)
                    ->orWhereRaw('LOWER(email) = ?', [$email])
                    ->first();
                if ($emp && $emp->status === 'inactive') {
                    return back()->withErrors([
                        'email' => 'Akun karyawan Anda saat ini sedang dinonaktifkan oleh Owner.',
                    ])->withInput($request->only('email'));
                }
            }

            auth()->login($user, true);
            $request->session()->regenerate();
            session(['hris_user_id' => $user->id]);

            $emp = \App\Models\HrisEmployee::where('auth_user_id', $user->id)
                ->orWhereRaw('LOWER(email) = ?', [$email])
                ->first();
            if ($emp) {
                session(['hris_active_emp_id' => $emp->id]);
            }

            if ($user->role === 'karyawan') {
                return redirect('/hris');
            }
            if ($user->isProduction()) {
                return redirect('/stock');
            }
            return redirect('/dashboard');
        }

        return back()->withErrors([
            'email' => 'Email atau password salah, atau akun belum didaftarkan oleh Owner.',
        ])->withInput($request->only('email'));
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

            if (!$user) {
                $msg = "Akses ditolak: Email {$googleUser->getEmail()} tidak terdaftar. Hanya penapict@gmail.com atau akun undangan Owner yang dapat masuk.";
                if ($source === 'hris') {
                    return redirect('/hris?google_error=' . urlencode($msg));
                }
                return redirect('/')->withErrors(['google' => $msg]);
            }

            if (($user->role === 'admin_cs' || $user->isProduction()) && $user->owner_id) {
                $member = \App\Models\TeamMember::whereRaw('LOWER(email) = ?', [$googleEmail])->where('user_id', $user->owner_id)->first();
                if ($member && $member->status === 'inactive') {
                    $msg = 'Akun Anda saat ini sedang dinonaktifkan oleh Owner.';
                    if ($source === 'hris') {
                        return redirect('/hris?google_error=' . urlencode($msg));
                    }
                    return redirect('/')->withErrors(['google' => $msg]);
                }
            }

            if ($user->role === 'karyawan') {
                $emp = \App\Models\HrisEmployee::where('auth_user_id', $user->id)
                    ->orWhereRaw('LOWER(email) = ?', [$googleEmail])
                    ->first();
                if ($emp && $emp->status === 'inactive') {
                    $msg = 'Akun karyawan Anda saat ini sedang dinonaktifkan oleh Owner.';
                    if ($source === 'hris') {
                        return redirect('/hris?google_error=' . urlencode($msg));
                    }
                    return redirect('/')->withErrors(['google' => $msg]);
                }
            }

            $user->google_id = $googleUser->getId();
            if (!$user->email_verified_at) {
                $user->email_verified_at = now();
            }
            $user->save();

            auth()->login($user, true);
            $request->session()->regenerate();
            session(['hris_user_id' => $user->id]);

            $emp = \App\Models\HrisEmployee::where('auth_user_id', $user->id)
                ->orWhereRaw('LOWER(email) = ?', [$googleEmail])
                ->first();
            if ($emp) {
                session(['hris_active_emp_id' => $emp->id]);
            }

            if ($source === 'hris' || $user->role === 'karyawan') {
                return redirect('/hris');
            }
            if ($user->isProduction()) {
                return redirect('/stock');
            }
            return redirect('/dashboard');

        } catch (\Exception $e) {
            $msg = 'Gagal login menggunakan Google.';
            if ($source === 'hris') {
                return redirect('/hris?google_error=' . urlencode($msg));
            }
            return redirect('/')->withErrors(['google' => $msg]);
        }
    }
}
