<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\User;
use App\Services\StudioHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicBookingController extends Controller
{
    public function showForm($token = null)
    {
        $owner = null;
        if ($token) {
            $owner = User::where('public_booking_token', $token)->first();
        }
        if (!$owner) {
            $owner = User::where('role', 'owner')->first() ?: User::first();
        }
        $effectiveOwner = $owner ? $owner->getEffectiveOwner() : null;
        $ownerId = $effectiveOwner ? $effectiveOwner->id : ($owner ? $owner->id : 1);

        if (!$effectiveOwner) {
            abort(404, 'Studio tidak ditemukan.');
        }

        $owner = $effectiveOwner;

        $studioPackages = \App\Models\StudioPackage::where('user_id', $ownerId)->get();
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

        // BUG-37: Simple math challenge for anti-bot protection
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        session(['public_booking_captcha' => $a + $b]);
        $captchaQuestion = "Berapa hasil {$a} + {$b}?";

        return view('public_booking', compact('owner', 'packages', 'bankAccounts', 'token', 'dpPercentage', 'captchaQuestion'));
    }

    public function submitForm(Request $request, $token = null)
    {
        // BUG-37: Honeypot check
        if ($request->filled('website_url')) {
            return response()->json(['success' => false, 'message' => 'Permintaan ditolak.'], 422);
        }

        $owner = null;
        if ($token) {
            $owner = User::where('public_booking_token', $token)->first();
        }
        if (!$owner) {
            $owner = User::where('role', 'owner')->first() ?: User::first();
        }
        $effectiveOwner = $owner ? $owner->getEffectiveOwner() : null;
        $ownerId = $effectiveOwner ? $effectiveOwner->id : ($owner ? $owner->id : 1);
        $owner = $effectiveOwner ?: $owner;

        // AMB-06 & UI-09: WhatsApp wajib, Instagram opsional, Sumber klien wajib dipilih
        $validated = $request->validate([
            'paket' => 'required|string|max:255',
            'groom_name' => 'required|string|max:255',
            'bride_name' => 'required|string|max:255',
            'parents_name' => 'required|string|max:255',
            'event_date' => 'required|date',
            'email' => 'required|email|max:255',
            'whatsapp' => 'required|string|min:8|max:30',
            'instagram' => 'nullable|string|max:255',
            'lead_source' => 'required|string|max:120',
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
        ]);

        // Verify math captcha when presented in session
        if ($request->has('captcha_answer')) {
            $expected = session('public_booking_captcha');
            if ($expected !== null && (int) $request->input('captcha_answer') !== (int) $expected) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jawaban verifikasi anti-bot salah. Silakan coba lagi.',
                ], 422);
            }
        }

        $groomName = strip_tags(trim($validated['groom_name']));
        $brideName = strip_tags(trim($validated['bride_name']));
        $clientName = "{$groomName} & {$brideName}";
        $parentsName = strip_tags(trim($validated['parents_name']));
        $paketName = strip_tags(trim($validated['paket']));
        $eventAddress = strip_tags(trim((string) $request->input('event_address', '')));
        $instagram = strip_tags(trim((string) ($validated['instagram'] ?? '')));
        $leadSource = strip_tags(trim($validated['lead_source']));

        // BUG-09: Normalize phone number cleanly
        $normalizedPhone = StudioHelper::normalizePhone($validated['whatsapp']);
        if (strlen($normalizedPhone) < 8) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp tidak valid.',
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
                $studioPkg = \App\Models\StudioPackage::where('user_id', $ownerId)->find($pkgId);
                if ($studioPkg) {
                    $packagePrice = (float) $studioPkg->price;
                    $paketName = $studioPkg->name;
                }
            }
        }

        if ($packagePrice <= 0) {
            $matchedPkg = \App\Models\StudioPackage::where('user_id', $ownerId)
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

        $notesArr = [];
        $notesArr[] = "Form Booking Publik — Menunggu Verifikasi Transfer DP";
        $notesArr[] = "Orang Tua: {$parentsName}";
        if ($akadTime) $notesArr[] = "Jam Akad/Pemberkatan: {$akadTime}";
        if ($receptionTime) $notesArr[] = "Jam Resepsi: {$receptionTime}";
        if ($request->filled('vendor_mua')) $notesArr[] = "Vendor MUA: " . strip_tags((string) $request->input('vendor_mua'));
        if ($request->filled('vendor_dekor')) $notesArr[] = "Vendor Dekor: " . strip_tags((string) $request->input('vendor_dekor'));
        if ($request->filled('vendor_attire')) $notesArr[] = "Vendor Attire: " . strip_tags((string) $request->input('vendor_attire'));
        if ($request->filled('notes')) $notesArr[] = "Catatan: " . strip_tags((string) $request->input('notes'));

        // BUG-04: Never record paid_amount = dpExpected before transfer verification!
        $booking = Booking::create([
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
        ]);

        // BUG-09: Link or create Lead and mark Booked
        StudioHelper::syncLeadForBooking($ownerId, $booking);

        StudioHelper::logActivity(
            $ownerId,
            'booking_created',
            "Booking Publik Baru: {$clientName}",
            "{$clientName} mengisi form booking ({$paketName}) — status Menunggu DP Rp " . number_format($dpExpected, 0, ',', '.'),
            'fa-regular fa-calendar-check',
            'purple',
            'Booking',
            (string) $booking->id,
            $clientName
        );

        $ownerPhone = $owner ? ($owner->business_wa_number ?: $owner->wa_number) : '';
        $ownerCleanPhone = StudioHelper::normalizePhone($ownerPhone);
        $formattedDp = number_format($dpExpected, 0, ',', '.');
        $studioName = ($owner && $owner->business_name) ? $owner->business_name : 'PENAPICT';

        $waMessage = "Halo Kak Admin {$studioName}, saya telah mengisi Form Booking {$studioName}:\n\n"
            . "Nama: *{$clientName}*\n"
            . "Tanggal Acara: *{$validated['event_date']}*\n"
            . "Paket: *{$paketName}*\n"
            . "Nominal DP ({$dpPercentage}%): *Rp {$formattedDp}*\n\n"
            . "Berikut saya lampirkan bukti transfer untuk verifikasi ya Kak.";

        $waUrl = $ownerCleanPhone !== '' ? "https://wa.me/{$ownerCleanPhone}?text=" . rawurlencode($waMessage) : null;

        return response()->json([
            'success' => true,
            'message' => 'Data Booking Berhasil Tersimpan! Silakan kirim bukti transfer DP melalui WhatsApp untuk verifikasi admin.',
            'booking_id' => $booking->id,
            'dp_required' => $dpExpected,
            'wa_url' => $waUrl,
        ]);
    }
}
