<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\User;
use App\Services\StudioHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PublicBookingController extends Controller
{
    protected function resolveBookingOwner(?string $token = null): ?User
    {
        if ($token !== null && trim($token) !== '') {
            $owner = User::where('public_booking_token', $token)->first();
            return $owner ? $owner->getEffectiveOwner() : null;
        }
        $owner = null;
        if (auth()->check()) {
            $owner = auth()->user()?->getEffectiveOwner();
        }
        if (!$owner) {
            $owner = User::whereRaw('LOWER(email) = ?', [User::OWNER_EMAIL])->first();
        }
        if (!$owner) {
            $owner = User::where('role', 'owner')->orderByDesc('id')->first() ?: User::first();
        }
        return $owner ? $owner->getEffectiveOwner() : null;
    }

    public function showForm($token = null)
    {
        $effectiveOwner = $this->resolveBookingOwner($token);
        $ownerId = $effectiveOwner ? $effectiveOwner->id : 1;

        if (!$effectiveOwner) {
            abort(404, 'Studio tidak ditemukan.');
        }

        $owner = $effectiveOwner;

        $studioPackages = \App\Models\StudioPackage::where('user_id', $ownerId)
            ->whereIn(\Illuminate\Support\Facades\DB::raw("LOWER(COALESCE(status, 'aktif'))"), ['aktif', 'active'])
            ->whereRaw("COALESCE(description, '') != ?", ['Otomatis ditarik dari data transaksi booking'])
            ->get();
        $packages = [];

        foreach ($studioPackages as $pkg) {
            $packages[] = [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'price' => (float) $pkg->price,
                'category' => $pkg->category,
                'desc' => $pkg->description ?: ($pkg->category ?: 'Paket Studio Profesional'),
            ];
        }

        $invPackages = \App\Models\InvoicePackage::where('user_id', $ownerId)->get();
        foreach ($invPackages as $invPkg) {
            $exists = collect($packages)->firstWhere('name', $invPkg->name);
            if (!$exists) {
                $packages[] = [
                    'id' => 'inv-' . $invPkg->id,
                    'name' => $invPkg->name,
                    'price' => (float) $invPkg->price,
                    'category' => 'Paket Lainnya',
                    'desc' => 'Paket Layanan Studio',
                ];
            }
        }

        $bankAccounts = [];
        if (!empty($owner->bank_account_number)) {
            $bankAccounts[] = [
                'bank' => $owner->bank_name ?: 'BANK UTAMA',
                'account_number' => $owner->bank_account_number,
                'account_name' => $owner->bank_account_name ?: ($owner->name ?? 'Admin'),
            ];
        }
        if (!empty($owner->bank_account_number_2)) {
            $bankAccounts[] = [
                'bank' => $owner->bank_name_2 ?: 'BANK ALTERNATIF',
                'account_number' => $owner->bank_account_number_2,
                'account_name' => $owner->bank_account_name_2 ?: ($owner->bank_account_name ?: ($owner->name ?? 'Admin')),
            ];
        }

        $dpPercentage = !empty($owner->dp_percentage) ? (float) $owner->dp_percentage : 20.0;
        $pelunasanDays = (int) ($owner->pelunasan_days ?? 7);
        $rescheduleMax = (int) ($owner->reschedule_max ?? 1);
        $rescheduleDays = (int) ($owner->reschedule_days ?? 60);
        $transportRule = trim((string) ($owner->transport_rule ?? ''))
            ?: 'Gratis untuk area Kebumen & Purwokerto; di luar area tersebut menyesuaikan jarak & kesepakatan.';
        $studioWaPhone = StudioHelper::normalizePhone(
            $owner->business_wa_number ?: ($owner->wa_number ?: ($owner->owner_whatsapp ?: $owner->notification_number))
        );

        // BUG-37: Simple math challenge for anti-bot protection
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        session(['public_booking_captcha' => $a + $b]);
        $captchaQuestion = "Berapa hasil {$a} + {$b}?";
        $useTurnstile = !empty(config('services.turnstile.site_key') ?: env('TURNSTILE_SITE_KEY'))
            && !empty(config('services.turnstile.secret') ?: env('TURNSTILE_SECRET_KEY'));

        return view('public_booking', compact(
            'owner',
            'packages',
            'bankAccounts',
            'token',
            'dpPercentage',
            'pelunasanDays',
            'rescheduleMax',
            'rescheduleDays',
            'transportRule',
            'studioWaPhone',
            'captchaQuestion',
            'useTurnstile'
        ));
    }

    public function submitForm(Request $request, $token = null)
    {
        // BUG-37: Honeypot check
        if ($request->filled('website_url')) {
            return response()->json(['success' => false, 'message' => 'Permintaan ditolak.'], 422);
        }

        $owner = $this->resolveBookingOwner($token);
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Studio tidak ditemukan.'], 404);
        }
        $ownerId = $owner->id;

        // BUG-37: Verify Cloudflare Turnstile (when both keys configured) or server math captcha BEFORE mutating any state
        $turnstileSiteKey = config('services.turnstile.site_key') ?: env('TURNSTILE_SITE_KEY');
        $turnstileSecret = config('services.turnstile.secret') ?: env('TURNSTILE_SECRET_KEY');
        if (!empty($turnstileSiteKey) && !empty($turnstileSecret)) {
            if ($resp = StudioHelper::verifyTurnstile($request)) {
                return $resp;
            }
        } else {
            $expected = session('public_booking_captcha');
            if ($expected === null || !$request->filled('captcha_answer') || (int) $request->input('captcha_answer') !== (int) $expected) {
                $newA = random_int(2, 9);
                $newB = random_int(1, 9);
                session(['public_booking_captcha' => $newA + $newB]);
                $newQuestion = "Berapa hasil {$newA} + {$newB}?";
                return response()->json([
                    'success' => false,
                    'message' => 'Jawaban verifikasi anti-bot tidak valid atau sesi kedaluwarsa. Silakan jawab tantangan baru.',
                    'captcha_question' => $newQuestion,
                    'errors' => [
                        'captcha_answer' => ['Jawaban verifikasi anti-bot tidak valid atau sesi kedaluwarsa.'],
                    ],
                ], 422);
            }
        }

        // AMB-06 & UI-09: WhatsApp wajib, Instagram opsional, Sumber klien wajib dipilih (always return 422 JSON even on non-Accept requests)
        $validator = Validator::make($request->all(), [
            'paket' => 'required|string|max:255',
            'groom_name' => 'required|string|max:255',
            'bride_name' => 'required|string|max:255',
            'parents_name' => 'required|string|max:255',
            'event_date' => 'required|date',
            'email' => 'required|email|max:255',
            'whatsapp' => 'required|string|min:8|max:30',
            'instagram' => 'nullable|string|max:255',
            'lead_source' => 'required|string|max:120',
            'transfer_proof' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ], [
            'paket.required' => 'Paket yang dipilih wajib diisi.',
            'groom_name.required' => 'Nama pengantin pria wajib diisi.',
            'bride_name.required' => 'Nama pengantin wanita wajib diisi.',
            'parents_name.required' => 'Nama kedua orang tua mempelai wajib diisi.',
            'event_date.required' => 'Tanggal acara wajib diisi.',
            'email.required' => 'Alamat email aktif wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'whatsapp.required' => 'Nomor WhatsApp aktif wajib diisi.',
            'lead_source.required' => 'Sumber informasi wajib dipilih.',
            'transfer_proof.file' => 'Bukti transfer harus berupa file yang valid.',
            'transfer_proof.mimes' => 'Format bukti transfer harus JPG, PNG, WEBP, atau PDF.',
            'transfer_proof.max' => 'Ukuran file bukti transfer maksimal 5MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $groomName = strip_tags(trim($validated['groom_name']));
        $brideName = strip_tags(trim($validated['bride_name']));
        $clientName = "{$groomName} & {$brideName}";
        $parentsName = strip_tags(trim($validated['parents_name']));
        $paketName = strip_tags(trim($validated['paket']));
        $eventAddress = strip_tags(trim((string) $request->input('event_address', '')));
        $instagram = strip_tags(trim((string) ($validated['instagram'] ?? '')));
        $leadSource = strip_tags(trim($validated['lead_source']));

        // BUG-09: Normalize phone number cleanly (08..., +62..., 62...)
        $normalizedPhone = StudioHelper::normalizePhone($validated['whatsapp']);
        if (!StudioHelper::isValidPhone($validated['whatsapp'])) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp tidak valid. Gunakan format 08... atau +62... (minimal 9 digit).',
            ], 422);
        }

        $akadTime = strip_tags(trim((string) $request->input('akad_time', '')));
        $receptionTime = strip_tags(trim((string) $request->input('reception_time', '')));
        $startTime = $akadTime ?: ($receptionTime ?: '08:00');

        // SEC-08: NEVER trust browser-submitted package_price, dp_amount, transport_fee, or total_dp
        $packagePrice = 0.0;
        $pkgId = $request->input('package_id');
        if ($pkgId) {
            if (is_string($pkgId) && str_starts_with($pkgId, 'inv-')) {
                $invPkg = \App\Models\InvoicePackage::where('user_id', $ownerId)->find(substr($pkgId, 4));
                if ($invPkg) {
                    $packagePrice = (float) $invPkg->price;
                    $paketName = $invPkg->name;
                }
            } else {
                $studioPkg = \App\Models\StudioPackage::where('user_id', $ownerId)
                    ->whereIn(\Illuminate\Support\Facades\DB::raw("LOWER(COALESCE(status, 'aktif'))"), ['aktif', 'active'])
                    ->find($pkgId);
                if ($studioPkg) {
                    $packagePrice = (float) $studioPkg->price;
                    $paketName = $studioPkg->name;
                }
            }
        }

        if ($packagePrice <= 0) {
            $matchedPkg = \App\Models\StudioPackage::where('user_id', $ownerId)
                ->whereIn(\Illuminate\Support\Facades\DB::raw("LOWER(COALESCE(status, 'aktif'))"), ['aktif', 'active'])
                ->whereRaw('LOWER(name) = ?', [strtolower($paketName)])
                ->first();
            if ($matchedPkg && $matchedPkg->price > 0) {
                $packagePrice = (float) $matchedPkg->price;
                $paketName = $matchedPkg->name;
            } else {
                $invPkg = \App\Models\InvoicePackage::where('user_id', $ownerId)
                    ->whereRaw('LOWER(name) = ?', [strtolower($paketName)])
                    ->first();
                if ($invPkg && $invPkg->price > 0) {
                    $packagePrice = (float) $invPkg->price;
                    $paketName = $invPkg->name;
                }
            }
        }

        $dpPercentage = ($owner && !empty($owner->dp_percentage)) ? (float) $owner->dp_percentage : 20.0;
        $dpExpected = round($packagePrice * ($dpPercentage / 100));

        // Upload bukti transfer DP ke penyimpanan server & catat URL di database
        $dpProofUrl = null;
        $dpProofUploadedAt = null;
        $dpProofIsImage = false;
        if ($request->hasFile('transfer_proof')) {
            $proofFile = $request->file('transfer_proof');
            if ($proofFile && $proofFile->isValid()) {
                $uploadDir = public_path('uploads/transfer_proofs');
                if (!File::isDirectory($uploadDir)) {
                    File::makeDirectory($uploadDir, 0755, true, true);
                }
                $ext = strtolower($proofFile->getClientOriginalExtension() ?: ($proofFile->guessExtension() ?: 'jpg'));
                $dpProofIsImage = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
                $filename = 'dp_proof_' . $ownerId . '_' . time() . '_' . Str::random(8) . '.' . $ext;
                $proofFile->move($uploadDir, $filename);
                $dpProofUrl = '/uploads/transfer_proofs/' . $filename;
                $dpProofUploadedAt = Carbon::now('Asia/Jakarta');
            }
        }
        $dpProofFullUrl = $dpProofUrl ? url($dpProofUrl) : null;

        $notesArr = [];
        $notesArr[] = $dpProofUrl
            ? "Form Booking Publik — Bukti Transfer DP Diunggah (Menunggu Verifikasi Admin)"
            : "Form Booking Publik — Menunggu Verifikasi Transfer DP";
        $notesArr[] = "Orang Tua: {$parentsName}";
        if ($akadTime) $notesArr[] = "Jam Akad/Pemberkatan: {$akadTime}";
        if ($receptionTime) $notesArr[] = "Jam Resepsi: {$receptionTime}";
        if ($request->filled('vendor_mua')) $notesArr[] = "Vendor MUA: " . strip_tags((string) $request->input('vendor_mua'));
        if ($request->filled('vendor_dekor')) $notesArr[] = "Vendor Dekor: " . strip_tags((string) $request->input('vendor_dekor'));
        if ($request->filled('vendor_attire')) $notesArr[] = "Vendor Attire: " . strip_tags((string) $request->input('vendor_attire'));
        if ($request->filled('notes')) $notesArr[] = "Catatan: " . strip_tags((string) $request->input('notes'));
        if ($dpProofFullUrl) $notesArr[] = "Bukti Transfer: {$dpProofFullUrl}";

        // BUG-04: Never record paid_amount = dpExpected before transfer verification!
        $bookingPayload = [
            'user_id' => $ownerId,
            'uuid' => (string) Str::uuid(),
            'client_name' => $clientName,
            'groom_name' => $groomName,
            'bride_name' => $brideName,
            'parents_name' => $parentsName,
            'client_wa_number' => $normalizedPhone,
            'client_email' => $validated['email'],
            'client_instagram' => $instagram ?: '-',
            'event_date' => $validated['event_date'],
            'start_time' => $startTime,
            'akad_time' => $akadTime ?: null,
            'reception_time' => $receptionTime ?: null,
            'event_address' => $eventAddress,
            'package_name' => $paketName,
            'package_price' => $packagePrice,
            'package_qty' => 1,
            'vendor_mua' => strip_tags((string) $request->input('vendor_mua', '')),
            'vendor_dekorasi' => strip_tags((string) $request->input('vendor_dekor', '')),
            'vendor_busana' => strip_tags((string) $request->input('vendor_attire', '')),
            'dp_required' => $dpExpected,
            'dp_amount' => $dpExpected,
            'transport_cost' => 0,
            'total_dp' => 0,
            'paid_amount' => 0,
            'total_income' => $packagePrice,
            'net_profit' => StudioHelper::calculateBookingProfit(new Booking([
                'user_id' => $ownerId,
                'package_name' => $paketName,
                'package_price' => $packagePrice,
                'package_qty' => 1,
            ]))['net_profit'],
            'lead_source' => $leadSource,
            'source' => $leadSource,
            'payment_status' => 'Menunggu DP',
            'production_status' => 'Pre-Event',
            'wa_form_filled_at' => Carbon::now('Asia/Jakarta'),
            'notes' => implode("\n", $notesArr),
        ];

        if (Schema::hasColumn('bookings', 'dp_proof_url')) {
            $bookingPayload['dp_proof_url'] = $dpProofUrl;
        }
        if (Schema::hasColumn('bookings', 'dp_proof_uploaded_at')) {
            $bookingPayload['dp_proof_uploaded_at'] = $dpProofUploadedAt;
        }

        $booking = Booking::create($bookingPayload);

        // BUG-09: Link or create Lead and mark Booked
        $lead = StudioHelper::syncLeadForBooking($ownerId, $booking);

        StudioHelper::logActivity(
            $ownerId,
            'booking_created',
            "Booking Publik Baru: {$clientName}",
            "{$clientName} mengisi form booking ({$paketName}) — status Menunggu DP Rp " . number_format($dpExpected, 0, ',', '.') . ($dpProofUrl ? ' (Bukti transfer diunggah)' : ''),
            'fa-regular fa-calendar-check',
            'purple',
            'Booking',
            (string) $booking->id,
            $clientName
        );

        // Prioritaskan nomor telepon / WhatsApp yang diatur di Profil Studio (business_wa_number)
        $ownerPhone = $owner
            ? ($owner->business_wa_number ?: ($owner->wa_number ?: ($owner->owner_whatsapp ?: $owner->notification_number)))
            : '';
        $ownerCleanPhone = StudioHelper::normalizePhone($ownerPhone);
        $formattedDp = number_format($dpExpected, 0, ',', '.');
        $studioName = ($owner && $owner->business_name) ? $owner->business_name : 'PENAPICT';

        $waMessage = "Halo Kak Admin {$studioName}, saya telah mengisi Form Booking {$studioName}:\n\n"
            . "Nama: *{$clientName}*\n"
            . "No. WA Klien: *{$normalizedPhone}*\n"
            . "Tanggal Acara: *{$validated['event_date']}*\n"
            . "Paket: *{$paketName}*\n"
            . "Nominal DP ({$dpPercentage}%): *Rp {$formattedDp}*\n";

        if ($dpProofFullUrl) {
            $waMessage .= "Bukti Transfer: {$dpProofFullUrl}\n\n"
                . "Mohon verifikasi pembayaran DP tersebut ya Kak.";
        } else {
            $waMessage .= "\nBerikut saya lampirkan bukti transfer untuk verifikasi ya Kak.";
        }

        $waUrl = $ownerCleanPhone !== '' ? "https://wa.me/{$ownerCleanPhone}?text=" . rawurlencode($waMessage) : null;

        // Kirim notifikasi otomatis via Fonnte ke nomor Profil Studio jika Fonnte terhubung
        $waAutoSent = false;
        if ($ownerCleanPhone !== '' && $owner && !empty($owner->fonnte_token)) {
            try {
                $fonntePayload = [
                    'target' => $ownerCleanPhone,
                    'message' => "📋 *BOOKING BARU DARI FORM PUBLIK*\n\n"
                        . "Nama Klien: *{$clientName}*\n"
                        . "No. WA Klien: {$normalizedPhone}\n"
                        . "Tanggal Acara: *{$validated['event_date']}*\n"
                        . "Paket: *{$paketName}*\n"
                        . "Nominal DP ({$dpPercentage}%): *Rp {$formattedDp}*\n"
                        . ($dpProofFullUrl ? "Bukti Transfer: {$dpProofFullUrl}\n" : "Status: Menunggu Upload / Verifikasi DP\n")
                        . "\nSilakan cek menu Booking / Keuangan untuk Verifikasi DP.",
                    'countryCode' => '62',
                ];
                if ($dpProofFullUrl && $dpProofIsImage) {
                    $fonntePayload['url'] = $dpProofFullUrl;
                }
                $fonnteRes = Http::timeout(8)->withHeaders([
                    'Authorization' => trim((string) $owner->fonnte_token),
                ])->asForm()->post('https://api.fonnte.com/send', $fonntePayload);

                $waAutoSent = $fonnteRes->successful() && (bool) ($fonnteRes->json('status') ?? true);
            } catch (\Throwable $e) {
                Log::warning('Fonnte auto-notify public booking failed: ' . $e->getMessage());
            }
        }

        // BUG-37: Consume used captcha so one challenge cannot be replayed for multiple submissions
        session()->forget('public_booking_captcha');

        return response()->json([
            'success' => true,
            'message' => $dpProofUrl
                ? 'Data Booking & Bukti Transfer Berhasil Tersimpan! Silakan lanjutkan konfirmasi ke WhatsApp Studio.'
                : 'Data Booking Berhasil Tersimpan! Silakan kirim bukti transfer DP melalui WhatsApp untuk verifikasi admin.',
            'booking_id' => $booking->id,
            'lead_id' => $lead?->id,
            'lead_status' => $lead?->status,
            'dp_required' => $dpExpected,
            'dp_proof_url' => $dpProofFullUrl,
            'studio_wa_number' => $ownerCleanPhone !== '' ? $ownerCleanPhone : null,
            'wa_sent_auto' => $waAutoSent,
            'wa_url' => $waUrl,
        ]);
    }
}
