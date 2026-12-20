<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Models\User;

class SettingsController extends Controller
{
    private function getUser()
    {
        $actor = Auth::user();
        return ($actor ? $actor->getEffectiveOwner() : null) ?? User::first();
    }

    public function index()
    {
        $user = $this->getUser();
        return view('settings', compact('user'));
    }

    public function saveToken(Request $request)
    {
        $request->validate([
            'fonnte_token' => 'required|string'
        ]);

        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found']);
        }

        $user->fonnte_token = trim((string) $request->fonnte_token);
        if ($user->wa_status !== 'disconnected') {
            $user->wa_status = 'disconnected';
        }

        // Generate a webhook secret if not exists
        if (!$user->webhook_secret) {
            $user->webhook_secret = Str::random(32);
        }

        $user->save();
        cache()->forget('wa-device-status:' . $user->id);

        return response()->json(['success' => true, 'message' => 'Token tersimpan']);
    }

    public function getDevice()
    {
        $user = $this->getUser();
        if (!$user || !$user->fonnte_token) {
            return response()->json(['success' => false, 'message' => 'Token not found']);
        }

        try {
            $response = Http::timeout(10)->withHeaders([
                'Authorization' => $user->fonnte_token
            ])->post('https://api.fonnte.com/device');

            $data = $response->json();

            if (isset($data['status']) && $data['status'] == false && isset($data['reason']) && str_contains(strtolower($data['reason']), 'rate limit')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terlalu banyak permintaan ke Fonnte. Silakan tunggu 1 menit lalu coba klik "Tampilkan QR" lagi.',
                    'data' => $data
                ]);
            }

            if (isset($data['device_status']) && $data['device_status'] == 'connect') {
                $user->wa_status = 'connected';
                if (isset($data['device'])) {
                    $user->wa_number = $data['device'];
                }
                $user->save();
                cache()->forget('wa-device-status:' . $user->id);
            } elseif (request()->query('get_qr') == '1') {
                $qrResponse = Http::timeout(10)->withHeaders([
                    'Authorization' => $user->fonnte_token
                ])->post('https://api.fonnte.com/qr');
                
                $qrData = $qrResponse->json();
                if (isset($qrData['url'])) {
                    $data['qr'] = $qrData['url'];
                } elseif (isset($qrData['status']) && $qrData['status'] == false) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal mengambil QR dari Fonnte: ' . ($qrData['reason'] ?? 'Unknown error')
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $data
            ]);
        } catch (\Exception $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'cURL error 28') || str_contains($msg, 'timeout')) {
                $msg = 'Koneksi ke Fonnte timeout (server Fonnte sedang sibuk). Silakan tunggu sebentar dan coba lagi.';
            }
            return response()->json(['success' => false, 'message' => $msg]);
        }
    }

    public function disconnect()
    {
        $user = $this->getUser();
        if (!$user || !$user->fonnte_token) {
            return response()->json(['success' => false, 'message' => 'Token not found']);
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => $user->fonnte_token
            ])->post('https://api.fonnte.com/disconnect');

            $user->wa_status = 'disconnected';
            $user->wa_number = null;
            // $user->fonnte_token = null; // optional: keep token, just disconnect
            $user->save();
            cache()->forget('wa-device-status:' . $user->id);

            return response()->json(['success' => true, 'message' => 'Disconnected successfully']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function saveNotifications(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found']);
        }

        $user->notification_number = $request->notification_number;
        $user->owner_whatsapp = $request->owner_whatsapp;
        $user->notify_hot_lead = $request->boolean('notify_hot_lead');
        $user->notify_human_takeover = $request->boolean('notify_human_takeover');
        
        $user->save();

        return response()->json(['success' => true, 'message' => 'Notifikasi tersimpan']);
    }

    public function saveBusinessProfile(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 401);
        }

        // BUG-31: Server-side validation on dp_percentage & unified business rules (always returns 422 even without Accept: application/json)
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'dp_percentage' => 'sometimes|required|integer|between:1,100',
            'pelunasan_days' => 'nullable|integer|between:0,365',
            'reschedule_max' => 'nullable|integer|between:0,10',
            'reschedule_days' => 'nullable|integer|between:0,365',
            'ai_persona_name' => 'nullable|string|max:100',
            'transport_rule' => 'nullable|string|max:500',
            'vendor_address' => 'nullable|string|max:255',
        ], [
            'dp_percentage.required' => 'Persentase DP wajib diisi.',
            'dp_percentage.integer' => 'Persentase DP harus berupa bilangan bulat.',
            'dp_percentage.between' => 'Persentase DP harus antara 1% hingga 100%.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $owner = $user->getEffectiveOwner() ?: $user;

        // SEC-09: Re-verify current password if changing primary bank account when one already exists
        $bankChanged = (
            ($request->has('bank_account_number') && trim((string) $request->input('bank_account_number')) !== trim((string) ($owner->bank_account_number ?? '')))
            || ($request->has('bank_name') && trim((string) $request->input('bank_name')) !== trim((string) ($owner->bank_name ?? '')))
        );
        if ($bankChanged && !empty($owner->bank_account_number)) {
            $confirmPwd = (string) $request->input('confirm_password', '');
            if ($confirmPwd === '' || !\Illuminate\Support\Facades\Hash::check($confirmPwd, auth()->user()->password)) {
                return response()->json([
                    'success' => false,
                    'require_password' => true,
                    'message' => 'Perubahan rekening bank memerlukan verifikasi password akun Anda saat ini.',
                ], 422);
            }
        }

        if ($request->has('business_name')) {
            $user->business_name = strip_tags((string) $request->business_name);
        }
        if ($request->has('business_wa_number')) {
            $user->business_wa_number = $request->business_wa_number;
        }
        if ($request->has('name')) {
            $user->name = strip_tags((string) $request->name);
        }
        if ($request->filled('email')) {
            $user->email = $request->email;
        }
        if ($request->has('category')) {
            $user->category = strip_tags((string) $request->category);
        }
        if ($request->has('business_description')) {
            $user->business_description = strip_tags((string) $request->business_description);
            $owner->business_description = $user->business_description;
        }
        if ($request->has('vendor_address')) {
            $user->vendor_address = strip_tags(trim((string) $request->input('vendor_address', '')));
            $owner->vendor_address = $user->vendor_address;
        }

        if ($request->has('tagline')) {
            $taglineVal = strip_tags(trim($request->input('tagline', '')));
            $user->tagline = $taglineVal ?: 'Elevate Your Moment Beyond Special';
            $owner->tagline = $user->tagline;
        }

        if ($request->input('remove_logo') == '1' || $request->input('remove_logo') === 'true') {
            $user->logo_url = null;
            $owner->logo_url = null;
        } elseif ($request->hasFile('logo')) {
            $file = $request->file('logo');
            if ($file->isValid()) {
                $destinationPath = public_path('uploads/logos');
                if (!file_exists($destinationPath)) {
                    @mkdir($destinationPath, 0777, true);
                }
                $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
                $filename = 'logo_' . $owner->id . '_' . time() . '.' . $extension;
                $file->move($destinationPath, $filename);
                $filePath = $destinationPath . '/' . $filename;

                $logoUrl = '/uploads/logos/' . $filename;
                if (file_exists($filePath) && filesize($filePath) < 2000000) {
                    $mime = mime_content_type($filePath) ?: ('image/' . $extension);
                    $base64 = base64_encode(file_get_contents($filePath));
                    $logoUrl = 'data:' . $mime . ';base64,' . $base64;
                }

                $user->logo_url = $logoUrl;
                $owner->logo_url = $logoUrl;
            }
        } elseif ($request->filled('logo_data')) {
            $user->logo_url = $request->input('logo_data');
            $owner->logo_url = $user->logo_url;
        }

        if ($request->has('bank_name')) {
            $user->bank_name = strip_tags((string) $request->input('bank_name'));
            $owner->bank_name = $user->bank_name;
        }
        if ($request->has('bank_account_number')) {
            $user->bank_account_number = strip_tags((string) $request->input('bank_account_number'));
            $owner->bank_account_number = $user->bank_account_number;
        }
        if ($request->has('bank_account_name')) {
            $user->bank_account_name = strip_tags((string) $request->input('bank_account_name'));
            $owner->bank_account_name = $user->bank_account_name;
        }

        if ($request->has('bank_name_2')) {
            $user->bank_name_2 = strip_tags((string) $request->input('bank_name_2'));
            $owner->bank_name_2 = $user->bank_name_2;
        }
        if ($request->has('bank_account_number_2')) {
            $user->bank_account_number_2 = strip_tags((string) $request->input('bank_account_number_2'));
            $owner->bank_account_number_2 = $user->bank_account_number_2;
        }
        if ($request->has('bank_account_name_2')) {
            $user->bank_account_name_2 = strip_tags((string) $request->input('bank_account_name_2'));
            $owner->bank_account_name_2 = $user->bank_account_name_2;
        }

        if ($request->has('dp_percentage')) {
            $user->dp_percentage = (int) $request->input('dp_percentage', 20);
            $owner->dp_percentage = $user->dp_percentage;
        }
        if ($request->has('pelunasan_days')) {
            $user->pelunasan_days = (int) $request->input('pelunasan_days', 7);
            $owner->pelunasan_days = $user->pelunasan_days;
        }
        if ($request->has('reschedule_max')) {
            $user->reschedule_max = (int) $request->input('reschedule_max', 1);
            $owner->reschedule_max = $user->reschedule_max;
        }
        if ($request->has('reschedule_days')) {
            $user->reschedule_days = (int) $request->input('reschedule_days', 60);
            $owner->reschedule_days = $user->reschedule_days;
        }
        if ($request->has('transport_rule')) {
            $user->transport_rule = strip_tags((string) $request->input('transport_rule'));
            $owner->transport_rule = $user->transport_rule;
        }
        if ($request->has('ai_persona_name')) {
            $personaRaw = strip_tags(trim((string) $request->input('ai_persona_name')));
            $ownerPersonal = trim((string) ($owner->name ?? ''));
            $bizName = $owner->business_name ?: 'PENAPICT';
            // BUG-26: Avoid using personal owner name as AI persona name
            if ($personaRaw === '' || ($ownerPersonal !== '' && strcasecmp($personaRaw, $ownerPersonal) === 0 && strcasecmp($ownerPersonal, $bizName) !== 0)) {
                $personaRaw = "Asisten {$bizName}";
            }
            $user->ai_persona_name = $personaRaw;
            $owner->ai_persona_name = $personaRaw;
        }
        if ($request->has('two_factor_enabled')) {
            $enabled = $request->boolean('two_factor_enabled');
            $user->two_factor_enabled = $enabled;
            $owner->two_factor_enabled = $enabled;
            User::where('owner_id', $owner->id)->update(['two_factor_enabled' => $enabled]);
        }

        // AMB-08: Ensure stored AI prompt in DB has all Settings placeholders hydrated
        if (empty(trim((string) $owner->ai_prompt)) || \App\Services\AiBrainService::hasTemplatePlaceholders($owner->ai_prompt) || $request->hasAny(['business_name', 'ai_persona_name', 'vendor_address', 'category'])) {
            $owner->ai_prompt = \App\Services\AiBrainService::hydratePromptForStorage(
                $owner->ai_prompt,
                $owner,
                $owner->ai_personality_type ?: 'casual'
            );
            $user->ai_prompt = $owner->ai_prompt;
        }

        $user->save();
        if ($owner->id !== $user->id) {
            $owner->business_name = $user->business_name;
            $owner->business_wa_number = $user->business_wa_number;
            $owner->category = $user->category;
            $owner->business_description = $user->business_description;
            $owner->save();
        } else {
            $owner->save();
        }

        // AMB-03: Sync updated business rules into Knowledge Base default_terms & rule FAQs
        if ($request->hasAny(['dp_percentage', 'pelunasan_days', 'reschedule_max', 'reschedule_days', 'transport_rule'])) {
            \App\Services\StudioHelper::syncBusinessRulesToKnowledge($owner);
        }

        if ($bankChanged) {
            \App\Services\StudioHelper::logActivity(
                $owner->id,
                'bank_account_updated',
                'Rekening Bank Diperbarui',
                "Nomor rekening studio diubah menjadi {$owner->bank_name} {$owner->bank_account_number} a.n. {$owner->bank_account_name}",
                'fa-solid fa-building-columns',
                'orange',
                'User',
                (string) $owner->id,
                auth()->user()?->name
            );
            if ($owner->email && !app()->runningUnitTests()) {
                try {
                    \App\Services\MailDeliveryService::send(
                        $owner->email,
                        $owner->name ?: 'Owner PENAPICT',
                        'Notifikasi Keamanan: Perubahan Rekening Bank Studio',
                        "<p>Rekening bank utama studio telah diubah menjadi:</p><p><strong>" . e($owner->bank_name) . " - " . e($owner->bank_account_number) . " (a.n. " . e($owner->bank_account_name) . ")</strong></p><p>Oleh: " . e(auth()->user()?->name) . "</p>"
                    );
                } catch (\Throwable $e) {
                }
            }
        }

        return response()->json([
            'success' => true,
            'logo_url' => $owner->getEffectiveLogoUrl(),
            'tagline' => $owner->getEffectiveTagline(),
            'business_name' => $owner->business_name,
            'message' => 'Business profile, aturan bisnis, dan informasi rekening berhasil disimpan',
        ]);
    }

    public function regeneratePublicTokens(Request $request)
    {
        $actor = Auth::user() ?? User::first();
        if (!$actor || !$actor->hasOwnerAccess()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $owner = $actor->getEffectiveOwner();

        $owner->public_booking_token = bin2hex(random_bytes(16));
        $owner->public_calendar_token = bin2hex(random_bytes(16));
        $owner->save();

        // SEC-05: Rotate dedicated public tokens for progress, review, invoice, and quotation
        \App\Models\Booking::where('user_id', $owner->id)->chunkById(100, function ($bookings) {
            foreach ($bookings as $b) {
                $b->public_progress_token = bin2hex(random_bytes(16));
                $b->public_review_token = bin2hex(random_bytes(16));
                $b->save();
            }
        });
        \App\Models\Invoice::where('user_id', $owner->id)->chunkById(100, function ($invoices) {
            foreach ($invoices as $inv) {
                $inv->public_token = bin2hex(random_bytes(16));
                $inv->save();
            }
        });
        \App\Models\Quotation::where('user_id', $owner->id)->chunkById(100, function ($quotations) {
            foreach ($quotations as $q) {
                $q->public_token = bin2hex(random_bytes(16));
                $q->save();
            }
        });

        \App\Services\StudioHelper::logActivity(
            $owner->id,
            'public_tokens_regenerated',
            'Link Publik Diperbarui',
            'Owner mencabut link form booking & feed kalender lama dan membuat token baru.',
            'fa-solid fa-rotate',
            'orange',
            null,
            null,
            $owner->name
        );

        return response()->json([
            'success' => true,
            'public_booking_url' => url('/book/' . $owner->public_booking_token),
            'public_calendar_url' => preg_replace('/^http:\/\//i', 'https://', url('/api/public/calendar/' . $owner->public_calendar_token . '.ics')),
            'message' => 'Token link publik berhasil diperbarui. Link lama tidak lagi berlaku.',
        ]);
    }

    public function saveThemeColor(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found']);
        }

        $color = $request->input('theme_color', '#4472c4');
        $owner = $user->getEffectiveOwner();
        $owner->theme_color = $color;
        $owner->save();

        if ($user->id !== $owner->id) {
            $user->theme_color = $color;
            $user->save();
        }

        \App\Models\HrisSetting::where('user_id', $owner->id)->update(['theme_color' => $color]);

        return response()->json(['success' => true, 'theme_color' => $color, 'message' => 'Warna tema aplikasi berhasil diperbarui!']);
    }

    public function changePassword(Request $request)
    {
        $user = Auth::user() ?? $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User tidak ditemukan'], 404);
        }

        $currentPassword = (string) $request->input('current_password');
        $newPassword = (string) $request->input('new_password');
        $confirmPassword = (string) $request->input('new_password_confirmation');

        if (strlen($newPassword) < 6) {
            return response()->json(['success' => false, 'message' => 'Password baru minimal 6 karakter.'], 422);
        }
        if ($newPassword !== $confirmPassword) {
            return response()->json(['success' => false, 'message' => 'Konfirmasi password baru tidak cocok.'], 422);
        }
        if (!empty($user->password) && !Hash::check($currentPassword, $user->password)) {
            return response()->json(['success' => false, 'message' => 'Password saat ini salah.'], 422);
        }

        $user->password = Hash::make($newPassword);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Password login berhasil diperbarui! Gunakan password baru saat login berikutnya.'
        ]);
    }

    /**
     * RT-05: List persistent database backups stored in PostgreSQL/SQLite (Owner only)
     */
    public function listBackups()
    {
        $actor = Auth::user();
        if (!$actor || !$actor->isOwner()) {
            return response()->json(['success' => false, 'message' => 'Hanya Owner studio yang dapat mengakses backup database.'], 403);
        }

        if (!\Illuminate\Support\Facades\Schema::hasTable('database_backups')) {
            return response()->json(['success' => true, 'backups' => []]);
        }

        $backups = \App\Models\DatabaseBackup::orderByDesc('id')
            ->limit(14)
            ->get(['id', 'filename', 'driver', 'size_bytes', 'summary', 'is_automatic', 'created_by', 'created_at']);

        return response()->json([
            'success' => true,
            'backups' => $backups,
        ]);
    }

    /**
     * RT-05: Trigger immediate persistent backup snapshot (Owner only)
     */
    public function createBackup()
    {
        $actor = Auth::user();
        if (!$actor || !$actor->isOwner()) {
            return response()->json(['success' => false, 'message' => 'Hanya Owner studio yang dapat membuat backup database.'], 403);
        }

        \Illuminate\Support\Facades\Artisan::call('db:backup-daily', ['--manual' => true]);

        $owner = $actor->getEffectiveOwner();
        \App\Services\StudioHelper::logActivity(
            $owner->id,
            'database_backup_created',
            'Backup Database Dibuat',
            'Owner membuat snapshot backup database penuh secara manual.',
            'fa-solid fa-database',
            'blue',
            null,
            null,
            $actor->name
        );

        return $this->listBackups();
    }

    /**
     * RT-05: Download off-site .json.gz database backup (Owner only)
     */
    public function downloadBackup($id)
    {
        $actor = Auth::user();
        if (!$actor || !$actor->isOwner()) {
            abort(403, 'Hanya Owner studio yang dapat mengunduh backup database.');
        }

        $backup = \App\Models\DatabaseBackup::findOrFail($id);
        $binary = base64_decode($backup->payload_base64, true);
        if ($binary === false) {
            abort(500, 'File backup rusak.');
        }

        $owner = $actor->getEffectiveOwner();
        \App\Services\StudioHelper::logActivity(
            $owner->id,
            'database_backup_downloaded',
            'Backup Database Diunduh',
            "Owner mengunduh file backup {$backup->filename}.",
            'fa-solid fa-download',
            'orange',
            null,
            null,
            $actor->name
        );

        return response($binary, 200, [
            'Content-Type' => 'application/gzip',
            'Content-Disposition' => 'attachment; filename="' . basename($backup->filename) . '"',
            'Content-Length' => (string) strlen($binary),
        ]);
    }

    /**
     * RT-05: Restore database from a stored snapshot backup (Owner only, explicit confirmation phrase required)
     */
    public function restoreBackup(\Illuminate\Http\Request $request, $id)
    {
        $actor = Auth::user();
        if (!$actor || !$actor->isOwner()) {
            return response()->json(['success' => false, 'message' => 'Hanya Owner studio yang dapat memulihkan backup database.'], 403);
        }

        if (trim((string) $request->input('confirm_phrase', '')) !== 'PULIHKAN BACKUP') {
            return response()->json([
                'success' => false,
                'message' => 'Ketik "PULIHKAN BACKUP" secara persis untuk konfirmasi pemulihan.',
            ], 422);
        }

        $backup = \App\Models\DatabaseBackup::findOrFail($id);
        $binary = base64_decode($backup->payload_base64, true);
        $decoded = $binary !== false ? @gzdecode($binary) : null;
        $dump = $decoded ? json_decode($decoded, true) : null;

        if (!is_array($dump) || empty($dump['tables']) || !is_array($dump['tables'])) {
            return response()->json(['success' => false, 'message' => 'Snapshot backup tidak valid atau rusak.'], 422);
        }

        // Save pre-restore safety snapshot before restoring
        try {
            \Illuminate\Support\Facades\Artisan::call('db:backup-daily', ['--manual' => true]);
        } catch (\Throwable $e) {
            \Log::warning('Pre-restore safety backup failed: ' . $e->getMessage());
        }

        $restoredCounts = \App\Console\Commands\RestoreDatabaseCommand::restoreDump($dump);
        $totalRows = array_sum($restoredCounts);

        $owner = $actor->getEffectiveOwner();
        \App\Services\StudioHelper::logActivity(
            $owner->id,
            'database_backup_restored',
            'Database Dipulihkan dari Backup',
            "Owner memulihkan {$totalRows} baris data dari snapshot {$backup->filename}.",
            'fa-solid fa-clock-rotate-left',
            'orange',
            null,
            null,
            $actor->name
        );

        return response()->json([
            'success' => true,
            'message' => "Pemulihan berhasil: {$totalRows} baris dari " . count($restoredCounts) . " tabel dipulihkan.",
            'restored_rows' => $totalRows,
            'restored_tables' => $restoredCounts,
        ]);
    }
}
