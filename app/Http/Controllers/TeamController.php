<?php

namespace App\Http\Controllers;

use App\Mail\TeamAccountActivatedEmail;
use App\Mail\TeamInvitationEmail;
use App\Mail\TeamResetPasswordEmail;
use App\Models\SystemActivity;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\MailDeliveryService;
use App\Services\StudioHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    protected function getUser()
    {
        return Auth::user() ?? User::first();
    }

    protected function normalizeTeamRoleLabel(string $raw): string
    {
        $r = strtolower(trim($raw));
        if (in_array($r, ['divisi produksi', 'production', 'divisi_produksi'], true)) {
            return 'Divisi Produksi';
        }
        if (in_array($r, ['finance & accounting', 'finance', 'finance_accounting'], true)) {
            return 'Finance & Accounting';
        }
        return 'Admin CS';
    }

    protected function mapTeamRoleSlug(string $label): string
    {
        return match ($this->normalizeTeamRoleLabel($label)) {
            'Divisi Produksi' => 'production',
            'Finance & Accounting' => 'finance',
            default => 'admin_cs',
        };
    }

    public function index()
    {
        $actor = $this->getUser();
        if (!$actor) {
            return redirect('/login');
        }

        if (!$actor->hasOwnerAccess()) {
            return redirect($actor->isProduction() ? '/stock' : '/dashboard')
                ->with('error', 'Akses dibatasi hanya untuk Owner dan Finance & Accounting.');
        }

        $user = $actor->getEffectiveOwner();

        $totalSeats = 99;
        $activeMembers = TeamMember::where('user_id', $user->id)->where('status', '!=', 'pending')->orderBy('created_at', 'desc')->get();
        $pendingMembers = TeamMember::where('user_id', $user->id)->where('status', 'pending')->orderBy('created_at', 'desc')->get();

        $activeAdminCount = TeamMember::where('user_id', $user->id)->where('status', 'active')->count();
        $pendingCount = $pendingMembers->count();

        $seatsUsed = 1 + $activeAdminCount;
        $seatsRemaining = max(0, $totalSeats - $seatsUsed);
        $activeCount = 1 + $activeMembers->count();

        // BUG-22: Owner shows actual owner name, not studio business name
        $ownerName = $user->name ?: 'Owner PENAPICT';
        $ownerEmail = $user->email ?: User::OWNER_EMAIL;

        return view('team', compact(
            'user',
            'ownerName',
            'ownerEmail',
            'activeMembers',
            'pendingMembers',
            'totalSeats',
            'seatsUsed',
            'seatsRemaining',
            'activeCount',
            'pendingCount'
        ));
    }

    public function getMembers()
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $totalSeats = 99;
        $activeMembers = TeamMember::where('user_id', $user->id)->where('status', '!=', 'pending')->orderBy('created_at', 'desc')->get();
        $pendingMembers = TeamMember::where('user_id', $user->id)->where('status', 'pending')->orderBy('created_at', 'desc')->get();

        $activeAdminCount = TeamMember::where('user_id', $user->id)->where('status', 'active')->count();
        $pendingCount = $pendingMembers->count();

        $seatsUsed = 1 + $activeAdminCount;
        $seatsRemaining = max(0, $totalSeats - $seatsUsed);
        $activeCount = 1 + $activeMembers->count();

        $ownerName = $user->name ?: 'Owner PENAPICT';
        $ownerEmail = $user->email ?: User::OWNER_EMAIL;

        $pendingMembersWithUrl = $pendingMembers->map(function ($m) {
            $arr = $m->toArray();
            $arr['invite_url'] = $m->token ? url('/invite/accept/' . $m->token) : null;
            return $arr;
        });

        return response()->json([
            'owner' => [
                'name' => $ownerName,
                'email' => $ownerEmail,
                'role' => 'Owner',
            ],
            'stats' => [
                'total_seats' => $totalSeats,
                'seats_used' => $seatsUsed,
                'seats_remaining' => $seatsRemaining,
                'active_count' => $activeCount,
                'pending_count' => $pendingCount,
            ],
            'active_members' => $activeMembers,
            'pending_members' => $pendingMembersWithUrl,
        ]);
    }

    public function invite(Request $request)
    {
        $actor = $this->getUser();
        if (!$actor) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        if (!$actor->hasOwnerAccess()) {
            return response()->json(['success' => false, 'error' => 'Hanya Owner atau Finance & Accounting yang dapat mengundang anggota tim.'], 403);
        }

        $user = $actor->getEffectiveOwner();

        // BUG-34: Require name and support Finance & Accounting role
        $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email',
            'role' => 'nullable|string',
        ], [
            'name.required' => 'Nama anggota wajib diisi.',
            'name.max' => 'Nama anggota maksimal 100 karakter.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $email = strtolower(trim($request->input('email')));
        $name = strip_tags(trim($request->input('name')));
        $role = $this->normalizeTeamRoleLabel((string) $request->input('role', 'Admin CS'));

        if ($email === strtolower($user->email)) {
            return response()->json([
                'success' => false,
                'error' => 'Email ini sudah terdaftar sebagai Owner.',
            ], 422);
        }

        $existing = TeamMember::where('user_id', $user->id)->where('email', $email)->first();
        if ($existing && $existing->status === 'active') {
            return response()->json([
                'success' => false,
                'error' => "Email ini sudah menjadi {$existing->role} aktif.",
            ], 422);
        }

        $activeAdminCount = TeamMember::where('user_id', $user->id)->where('status', 'active')->count();
        if ((1 + $activeAdminCount) >= 99) {
            return response()->json([
                'success' => false,
                'error' => 'Kapasitas seat tim Anda sudah mencapai batas maksimal (99 seats).',
            ], 422);
        }

        $token = Str::random(64);
        if ($existing) {
            $existing->name = $name;
            $existing->role = $role;
            $existing->token = $token;
            $existing->status = 'pending';
            $existing->invited_at = now();
            $existing->save();
            $member = $existing;
        } else {
            $member = TeamMember::create([
                'user_id' => $user->id,
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'status' => 'pending',
                'invited_at' => now(),
                'token' => $token,
            ]);
        }

        $mailSent = false;
        $mailDriver = null;
        $mailError = null;
        try {
            $mailable = new TeamInvitationEmail($member, $user);
            $deliveryResult = MailDeliveryService::send(
                $email,
                $name,
                $mailable->envelope()->subject,
                $mailable->render()
            );
            $mailSent = (bool) ($deliveryResult['success'] ?? false);
            $mailDriver = $deliveryResult['driver'] ?? null;
            $mailError = $deliveryResult['error'] ?? null;

            // Notify Owner as security audit record
            if ($user->email) {
                MailDeliveryService::send(
                    $user->email,
                    $user->name ?: 'Owner PENAPICT',
                    'Notifikasi Keamanan: Anggota Tim Baru Diundang',
                    "<p>Anda baru saja mengundang <strong>" . e($name) . "</strong> (" . e($email) . ") sebagai <strong>" . e($role) . "</strong>.</p><p>Tautan berlaku 48 jam dan hanya sekali pakai.</p>"
                );
            }
        } catch (\Throwable $e) {
            $mailError = $e->getMessage();
            Log::error('TeamInvitationEmail failed: ' . $e->getMessage());
        }

        StudioHelper::logActivity(
            $user->id,
            'team_invited',
            'Undang Anggota Tim',
            "Mengundang {$name} ({$email}) sebagai {$role}",
            'fa-solid fa-user-plus',
            'purple',
            'TeamMember',
            (string) $member->id,
            $user->name
        );

        return response()->json([
            'success' => true,
            'message' => $mailSent
                ? 'Undangan berhasil dikirim ke ' . $email
                : 'Undangan tersimpan, namun email gagal terkirim (' . ($mailError ?: 'periksa konfigurasi SMTP/Brevo') . '). Anda dapat menyalin link undangan.',
            'mail_sent' => $mailSent,
            'mail_driver' => $mailDriver,
            'mail_error' => $mailError,
            'invite_url' => url('/invite/accept/' . $member->token),
            'member' => $member,
        ]);
    }

    public function resendInvite($id)
    {
        $actor = $this->getUser();
        if (!$actor || !$actor->hasOwnerAccess()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $user = $actor->getEffectiveOwner();

        $member = TeamMember::findForOwner($user->id, $id);
        if (!$member) {
            abort(404);
        }
        $this->authorize('update', $member);
        $member->token = Str::random(64);
        $member->invited_at = now();
        $member->save();

        $mailSent = false;
        $mailDriver = null;
        $mailError = null;
        try {
            $mailable = new TeamInvitationEmail($member, $user);
            $deliveryResult = MailDeliveryService::send(
                $member->email,
                $member->name,
                $mailable->envelope()->subject,
                $mailable->render()
            );
            $mailSent = (bool) ($deliveryResult['success'] ?? false);
            $mailDriver = $deliveryResult['driver'] ?? null;
            $mailError = $deliveryResult['error'] ?? null;
        } catch (\Throwable $e) {
            $mailError = $e->getMessage();
            Log::error('TeamInvitationEmail resend failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'mail_sent' => $mailSent,
            'mail_driver' => $mailDriver,
            'mail_error' => $mailError,
            'invite_url' => url('/invite/accept/' . $member->token),
            'message' => $mailSent
                ? 'Undangan berhasil dikirim ulang ke ' . $member->email
                : 'Link undangan diperbarui, namun email gagal terkirim (' . ($mailError ?: 'periksa konfigurasi SMTP/Brevo') . '). Anda dapat menyalin link undangan.',
        ]);
    }

    public function sendResetPassword($id)
    {
        $actor = $this->getUser();
        if (!$actor || !$actor->hasOwnerAccess()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $user = $actor->getEffectiveOwner();

        $member = TeamMember::findForOwner($user->id, $id);
        if (!$member) {
            abort(404);
        }
        $this->authorize('update', $member);
        $member->token = Str::random(64);
        $member->reset_token = $member->token;
        $member->reset_sent_at = now();
        $member->invited_at = now();
        $member->save();

        try {
            $mailable = new TeamResetPasswordEmail($member, $user);
            MailDeliveryService::send(
                $member->email,
                $member->name,
                $mailable->envelope()->subject,
                $mailable->render()
            );
        } catch (\Throwable $e) {
            Log::error('TeamResetPasswordEmail failed: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'reset_url' => url('/reset-password/' . $member->token),
            'message' => 'Email reset password berhasil dikirim.',
        ]);
    }

    public function toggleStatus($id)
    {
        $actor = $this->getUser();
        if (!$actor || !$actor->hasOwnerAccess()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $user = $actor->getEffectiveOwner();

        $member = TeamMember::findForOwner($user->id, $id);
        if (!$member) {
            abort(404);
        }
        $this->authorize('update', $member);
        $newStatus = ($member->status === 'active') ? 'inactive' : 'active';
        $member->status = $newStatus;
        $member->save();

        // SEC-09: Immediate session revocation on deactivation
        if ($newStatus === 'inactive') {
            $memberUser = User::whereRaw('LOWER(email) = ?', [strtolower($member->email)])
                ->where('owner_id', $user->id)
                ->first();
            if ($memberUser) {
                $memberUser->remember_token = null;
                $memberUser->save();
                try {
                    if (DB::getSchemaBuilder()->hasTable('sessions')) {
                        DB::table('sessions')->where('user_id', $memberUser->id)->delete();
                    }
                } catch (\Throwable $e) {
                    // ignore if array/cookie driver
                }
            }
        }

        StudioHelper::logActivity(
            $user->id,
            'team_status_changed',
            'Status Anggota Tim Diubah',
            ($newStatus === 'active' ? 'Mengaktifkan kembali ' : 'Menonaktifkan ') . "{$member->role} {$member->email}",
            'fa-solid fa-user-shield',
            $newStatus === 'active' ? 'green' : 'orange',
            'TeamMember',
            (string) $member->id,
            $user->name
        );

        $totalSeats = 99;
        $activeAdminCount = TeamMember::where('user_id', $user->id)->where('status', 'active')->count();
        $seatsUsed = 1 + $activeAdminCount;
        $seatsRemaining = max(0, $totalSeats - $seatsUsed);
        $activeCount = 1 + TeamMember::where('user_id', $user->id)->where('status', '!=', 'pending')->count();
        $pendingCount = TeamMember::where('user_id', $user->id)->where('status', 'pending')->count();

        return response()->json([
            'success' => true,
            'status' => $newStatus,
            'is_active' => $newStatus === 'active',
            'stats' => [
                'total_seats' => $totalSeats,
                'seats_used' => $seatsUsed,
                'seats_remaining' => $seatsRemaining,
                'active_count' => $activeCount,
                'pending_count' => $pendingCount,
            ],
            'message' => $newStatus === 'active' ? "{$member->role} berhasil diaktifkan kembali." : "{$member->role} berhasil dinonaktifkan.",
        ]);
    }

    public function deleteMember($id)
    {
        $actor = $this->getUser();
        if (!$actor || !$actor->hasOwnerAccess()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
        $user = $actor->getEffectiveOwner();

        $member = TeamMember::findForOwner($user->id, $id);
        if (!$member) {
            abort(404);
        }
        $this->authorize('delete', $member);
        $email = $member->email;
        $wasPending = ($member->status === 'pending');

        $memberUser = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->where('owner_id', $user->id)->first();
        if ($memberUser) {
            $memberUser->remember_token = null;
            $memberUser->owner_id = null;
            $memberUser->save();
            try {
                if (DB::getSchemaBuilder()->hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $memberUser->id)->delete();
                }
            } catch (\Throwable $e) {
            }
        }

        $member->delete();

        StudioHelper::markActivitySubjectDeleted($user->id, 'TeamMember', (string) $id);
        StudioHelper::logActivity(
            $user->id,
            'team_deleted',
            $wasPending ? 'Undangan Tim Dibatalkan' : 'Anggota Tim Dihapus',
            ($wasPending ? 'Membatalkan undangan untuk ' : 'Menghapus akses tim ') . $email,
            'fa-solid fa-user-minus',
            'red',
            'TeamMember',
            (string) $id,
            $user->name
        );

        $totalSeats = 99;
        $activeAdminCount = TeamMember::where('user_id', $user->id)->where('status', 'active')->count();
        $seatsUsed = 1 + $activeAdminCount;
        $seatsRemaining = max(0, $totalSeats - $seatsUsed);
        $activeCount = 1 + TeamMember::where('user_id', $user->id)->where('status', '!=', 'pending')->count();
        $pendingCount = TeamMember::where('user_id', $user->id)->where('status', 'pending')->count();

        return response()->json([
            'success' => true,
            'stats' => [
                'total_seats' => $totalSeats,
                'seats_used' => $seatsUsed,
                'seats_remaining' => $seatsRemaining,
                'active_count' => $activeCount,
                'pending_count' => $pendingCount,
            ],
            'message' => $wasPending ? 'Undangan berhasil dibatalkan.' : 'Anggota berhasil dihapus.',
        ]);
    }

    public function showAcceptInvite($token)
    {
        if (empty($token)) {
            return view('team_accept_invite', [
                'token' => '',
                'member' => null,
                'isPasswordReset' => false,
                'error' => 'Tautan tidak valid.',
            ]);
        }

        // 1. Check team invite / team reset token
        $member = TeamMember::where('token', $token)->first();
        if ($member) {
            // SEC-09: Enforce 48h expiry
            $refTime = $member->reset_sent_at ?: $member->invited_at;
            if ($refTime && $refTime->copy()->addHours(48)->isPast()) {
                return view('team_accept_invite', [
                    'token' => $token,
                    'member' => null,
                    'isPasswordReset' => false,
                    'error' => 'Tautan undangan ini sudah kedaluwarsa (batas 48 jam). Hubungi Owner untuk mengirim ulang undangan.',
                ]);
            }

            return view('team_accept_invite', [
                'token' => $token,
                'member' => $member,
                'isPasswordReset' => false,
                'error' => null,
            ]);
        }

        // 2. Check User self-service forgot password token (UI-06)
        $hashedToken = hash('sha256', $token);
        $resetUser = User::where('password_reset_token', $hashedToken)->first();
        if ($resetUser) {
            if (!$resetUser->password_reset_expires_at || $resetUser->password_reset_expires_at->isPast()) {
                return view('team_accept_invite', [
                    'token' => $token,
                    'member' => null,
                    'isPasswordReset' => true,
                    'error' => 'Tautan reset password ini sudah kedaluwarsa. Silakan ajukan permintaan lupa password kembali.',
                ]);
            }

            return view('team_accept_invite', [
                'token' => $token,
                'member' => (object) ['name' => $resetUser->name, 'email' => $resetUser->email, 'role' => $resetUser->role],
                'isPasswordReset' => true,
                'error' => null,
            ]);
        }

        return view('team_accept_invite', [
            'token' => $token,
            'member' => null,
            'isPasswordReset' => false,
            'error' => 'Tautan undangan atau reset password sudah pernah digunakan atau tidak ditemukan.',
        ]);
    }

    public function processAcceptInvite(Request $request, $token)
    {
        // Check self-service User password reset first
        $hashedToken = hash('sha256', $token);
        $resetUser = User::where('password_reset_token', $hashedToken)->first();
        if ($resetUser) {
            if (!$resetUser->password_reset_expires_at || $resetUser->password_reset_expires_at->isPast()) {
                return back()->with('error', 'Tautan reset password sudah kedaluwarsa.');
            }
            $request->validate([
                'password' => 'required|min:8|confirmed',
            ]);
            $resetUser->password = Hash::make($request->input('password'));
            $resetUser->password_reset_token = null;
            $resetUser->password_reset_expires_at = null;
            $resetUser->save();

            StudioHelper::logActivity(
                $resetUser->getEffectiveOwnerId(),
                'password_reset',
                'Password Akun Direset',
                "{$resetUser->email} mengatur ulang password melalui tautan email",
                'fa-solid fa-key',
                'blue',
                'User',
                (string) $resetUser->id,
                $resetUser->name
            );

            auth()->login($resetUser);
            $request->session()->regenerate();
            session(['last_activity_at' => time()]);
            return redirect($resetUser->isProduction() ? '/stock' : ($resetUser->isFinance() ? '/finance' : '/dashboard'))
                ->with('success', 'Password berhasil diperbarui.');
        }

        $member = TeamMember::where('token', $token)->first();
        if (!$member) {
            return redirect('/invite/accept/' . $token);
        }

        $refTime = $member->reset_sent_at ?: $member->invited_at;
        if ($refTime && $refTime->copy()->addHours(48)->isPast()) {
            return redirect('/invite/accept/' . $token);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'password' => 'required|min:8|confirmed',
        ]);

        $owner = User::find($member->user_id);
        $adminName = strip_tags(trim($request->input('name')));
        $userRole = $this->mapTeamRoleSlug($member->role ?? 'Admin CS');
        $twoFactorDefault = $owner ? (bool) $owner->two_factor_enabled : true;

        $user = User::whereRaw('LOWER(email) = ?', [strtolower($member->email)])->first();
        if (!$user) {
            $user = User::create([
                'name' => $adminName,
                'email' => strtolower($member->email),
                'password' => Hash::make($request->input('password')),
                'role' => $userRole,
                'owner_id' => $owner ? $owner->id : null,
                'business_name' => $owner ? $owner->business_name : 'PENAPICT',
                'two_factor_enabled' => $twoFactorDefault,
                'email_verified_at' => now(),
            ]);
        } else {
            $user->name = $adminName;
            $user->password = Hash::make($request->input('password'));
            $user->role = $userRole;
            $user->owner_id = $owner ? $owner->id : null;
            $user->business_name = $owner ? $owner->business_name : $user->business_name;
            $user->two_factor_enabled = $twoFactorDefault;
            $user->email_verified_at = now();
            $user->save();
        }

        $member->name = $adminName;
        $member->status = 'active';
        $member->joined_at = now();
        $member->token = null; // Single-use token
        $member->reset_token = null;
        $member->save();

        try {
            $mailable = new TeamAccountActivatedEmail($member, $user);
            MailDeliveryService::send(
                $user->email,
                $user->name,
                $mailable->envelope()->subject,
                $mailable->render()
            );
        } catch (\Throwable $e) {
            Log::error('TeamAccountActivatedEmail failed: ' . $e->getMessage());
        }

        if ($owner) {
            $roleTitle = $this->normalizeTeamRoleLabel($member->role ?? 'Admin CS');
            StudioHelper::logActivity(
                $owner->id,
                'team_activated',
                'Anggota Tim Bergabung',
                "{$roleTitle} {$user->name} ({$user->email}) telah mengaktifkan akun dan bergabung ke workspace",
                'fa-solid fa-user-check',
                'green',
                'TeamMember',
                (string) $member->id,
                $user->name
            );
        }

        auth()->login($user);
        $request->session()->regenerate();
        session(['last_activity_at' => time()]);
        if ($user->isProduction()) {
            return redirect('/stock')->with('success', 'Akun Divisi Produksi berhasil diaktifkan.');
        }
        if ($user->isFinance()) {
            return redirect('/finance')->with('success', 'Akun Finance & Accounting berhasil diaktifkan.');
        }
        return redirect('/dashboard')->with('success', 'Akun Admin CS berhasil diaktifkan.');
    }
}
