<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Booking;
use App\Models\User;
use Carbon\Carbon;

class PublicBookingController extends Controller
{
    /**
     * Show public booking form for clients
     */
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

        if (!$owner) {
            abort(404, 'Studio tidak ditemukan.');
        }

        // Available packages
        $packages = [
            [
                'id' => 'pkg-wedding-exclusive',
                'name' => 'Wedding Exclusive (Akad & Resepsi)',
                'price' => 3500000,
                'desc' => 'Liputan Lengkap Hari H, 2 Fotografer, 1 Videografer Cinematic, Album Magnetic, Flashdisk Master & Cetak',
            ],
            [
                'id' => 'pkg-wedding-akad',
                'name' => 'Wedding Intimate (Akad Saja / Resepsi Saja)',
                'price' => 2000000,
                'desc' => 'Liputan 4-5 Jam Acara, 1 Fotografer, 1 Videografer, Album Standar & All Edited Files',
            ],
            [
                'id' => 'pkg-prewed',
                'name' => 'Pre-Wedding Studio & Outdoor',
                'price' => 1750000,
                'desc' => '3 Jam Sesi Foto, 2 Kostum, 10 Retouched Photos, Cetak 16RS + Pigura Premium, Video Teaser',
            ],
            [
                'id' => 'pkg-engagement',
                'name' => 'Lamaran / Engagement Session',
                'price' => 1500000,
                'desc' => 'Liputan Acara Tunangan / Lamaran, 1 Fotografer, 1 Videografer Highlight, All High-Res Files',
            ],
            [
                'id' => 'pkg-wisuda-family',
                'name' => 'Wisuda & Family Studio',
                'price' => 750000,
                'desc' => '1 Jam Sesi Studio AC, Max 8 Orang, 5 Edited Photos, Cetak 12R + Frame Minimalis',
            ],
        ];

        // Bank payment accounts (diambil dinamis dari profil Owner / Admin)
        $bankAccounts = [];
        if (!empty($owner->bank_account_number)) {
            $bankAccounts[] = [
                'bank' => $owner->bank_name ?: 'BANK UTAMA',
                'account_number' => $owner->bank_account_number,
                'account_name' => $owner->bank_account_name ?: ($owner->name ?? 'Admin'),
            ];
        } else {
            $bankAccounts[] = [
                'bank' => 'BNI',
                'account_number' => '0431063867',
                'account_name' => 'Umi Salamah',
            ];
        }

        if (!empty($owner->bank_account_number_2)) {
            $bankAccounts[] = [
                'bank' => $owner->bank_name_2 ?: 'BANK ALTERNATIF',
                'account_number' => $owner->bank_account_number_2,
                'account_name' => $owner->bank_account_name_2 ?: ($owner->bank_account_name ?: 'Umi Salamah'),
            ];
        } elseif (empty($owner->bank_account_number)) {
            $bankAccounts[] = [
                'bank' => 'BRI',
                'account_number' => '003201028500532',
                'account_name' => 'Umi Salamah',
            ];
        }

        $dpPercentage = !empty($owner->dp_percentage) ? floatval($owner->dp_percentage) : 20.0;

        return view('public_booking', compact('owner', 'packages', 'bankAccounts', 'token', 'dpPercentage'));
    }

    /**
     * Store public client booking submission
     */
    public function submitForm(Request $request, $token = null)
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

        // Validate strictly according to client instructions:
        // Wajib diisi:
        // 1. paket yang dipilih
        // 2. nama mempelai laki laki
        // 3. nama mempelai perempuan
        // 4. nama ortu
        // 5. tanggal acara
        // 6. Email
        // 7. instagram
        // 8. Total dp
        $validated = $request->validate([
            'paket' => 'required|string|max:255',
            'groom_name' => 'required|string|max:255',
            'bride_name' => 'required|string|max:255',
            'parents_name' => 'required|string|max:255',
            'event_date' => 'required|date',
            'email' => 'required|email|max:255',
            'instagram' => 'required|string|max:255',
            'total_dp' => 'required|numeric|min:0',
        ], [
            'paket.required' => 'Paket yang dipilih wajib diisi.',
            'groom_name.required' => 'Nama mempelai laki-laki wajib diisi.',
            'bride_name.required' => 'Nama mempelai perempuan wajib diisi.',
            'parents_name.required' => 'Nama orang tua wajib diisi.',
            'event_date.required' => 'Tanggal acara wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'instagram.required' => 'Akun Instagram wajib diisi.',
            'total_dp.required' => 'Total DP yang dibayarkan wajib diisi.',
        ]);

        $uuid = (string) Str::uuid();

        // Groom & Bride combined into client_name for dashboard & calendar display
        $groomName = trim($validated['groom_name']);
        $brideName = trim($validated['bride_name']);
        $clientName = "{$groomName} & {$brideName}";

        // WhatsApp Contact (optional or filled)
        $clientPhone = $request->input('client_phone') ?: ($request->input('whatsapp') ?: '-');
        $cleanPhone = preg_replace('/[^0-9]/', '', $clientPhone);
        if ($cleanPhone && str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62' . substr($cleanPhone, 1);
        }

        // Time fields
        $akadTime = $request->input('akad_time');
        $receptionTime = $request->input('reception_time');
        $startTime = $akadTime ?: ($receptionTime ?: '08:00');

        // Financial fields
        $packagePrice = floatval($request->input('package_price', 0));
        $dpAmount = floatval($request->input('dp_amount', 0));
        $transportCost = floatval($request->input('transport_fee', $request->input('transport_cost', 0)));
        $totalDp = floatval($validated['total_dp']);

        // If package price wasn't specified directly, infer from master packages or default
        if ($packagePrice <= 0) {
            $matchedPkg = \App\Models\StudioPackage::where('name', $validated['paket'])->first();
            if ($matchedPkg && $matchedPkg->price > 0) {
                $packagePrice = (float) $matchedPkg->price;
            } elseif (stripos($validated['paket'], 'exclusive') !== false) {
                $packagePrice = 3500000;
            } elseif (stripos($validated['paket'], 'wisuda') !== false) {
                $packagePrice = 1500000;
            } elseif (stripos($validated['paket'], 'prewed') !== false) {
                $packagePrice = 2500000;
            } elseif ($totalDp > 0) {
                $packagePrice = max($totalDp * 2, 1000000);
            } else {
                $packagePrice = 1500000;
            }
        }

        $totalIncome = $packagePrice > 0 ? ($packagePrice + $transportCost) : max($totalDp, 0);

        // Sortir Foto selection (Sortir Sendiri / Diserahkan Tim Penapict)
        $photoSortOption = $request->input('photo_sort_option', 'Diserahkan Tim Penapict');

        // Create booking record
        $booking = Booking::create([
            'user_id' => $ownerId,
            'uuid' => $uuid,
            'client_name' => $clientName,
            'groom_name' => $groomName,
            'bride_name' => $brideName,
            'parents_name' => $validated['parents_name'],
            'client_wa_number' => $clientPhone ?: '-',
            'client_email' => $validated['email'],
            'client_instagram' => $validated['instagram'],
            'event_date' => $validated['event_date'],
            'start_time' => $startTime,
            'akad_time' => $akadTime,
            'reception_time' => $receptionTime,
            'client_address' => $request->input('event_address', ''),
            'event_address' => $request->input('event_address', ''),
            'maps_link' => $request->input('maps_link'),
            'package_name' => $validated['paket'],
            'package_price' => $packagePrice,
            'package_qty' => 1,
            'vendor_mua' => $request->input('vendor_mua'),
            'vendor_henna' => $request->input('vendor_henna'),
            'vendor_busana' => $request->input('vendor_busana'),
            'vendor_hiburan' => $request->input('vendor_hiburan'),
            'vendor_mc' => $request->input('vendor_mc'),
            'vendor_dekorasi' => $request->input('vendor_dekorasi'),
            'vendor_wo' => $request->input('vendor_wo'),
            'notes' => $request->input('special_request', $request->input('notes')),
            'sort_foto' => $photoSortOption,
            'dp_amount' => $dpAmount,
            'transport_cost' => $transportCost,
            'total_dp' => $totalDp,
            'paid_amount' => $totalDp,
            'total_income' => $totalIncome,
            'lead_source' => $request->input('lead_source', 'Form Booking Website Penapict'),
            'source' => $request->input('lead_source', 'Form Booking Website Penapict'),
            'payment_status' => $totalDp > 0 ? 'DP 1' : 'Belum DP',
            'production_status' => 'Pre-Event',
            'wa_form_filled_at' => Carbon::now(),
        ]);

        // Record Activity Feed on Dashboard
        try {
            if (class_exists(\App\Models\SystemActivity::class)) {
                \App\Models\SystemActivity::create([
                    'user_id' => $ownerId,
                    'type' => 'booking_created',
                    'title' => "Booking Baru: {$clientName}",
                    'description' => "Paket {$booking->package_name} tgl {$booking->event_date->format('d/m/Y')}. DP Rp " . number_format($totalDp, 0, ',', '.'),
                    'icon' => 'fa-calendar-check',
                ]);
            }
        } catch (\Throwable $e) {
            // Non-critical, ignore if table differs
        }

        // WhatsApp Confirmation Link to Studio Admin/Owner
        $ownerPhone = $owner ? ($owner->business_wa_number ?: $owner->wa_number) : '';
        $ownerCleanPhone = preg_replace('/[^0-9]/', '', $ownerPhone);
        if (str_starts_with($ownerCleanPhone, '0')) {
            $ownerCleanPhone = '62' . substr($ownerCleanPhone, 1);
        }

        $formattedDate = Carbon::parse($booking->event_date)->translatedFormat('d F Y');
        $formattedDp = number_format($totalDp, 0, ',', '.');
        $studioName = $owner->business_name ?? 'Penapict';

        $waMessage = "Halo Kak Admin {$studioName}, saya telah mengisi Form Booking PENAPICT:\n\n"
            . "📋 *Data Booking:*\n"
            . "• Mempelai: {$clientName}\n"
            . "• Paket: {$booking->package_name}\n"
            . "• Tanggal: {$formattedDate}\n"
            . "• Sortir Foto: {$booking->sort_foto}\n"
            . "• Total DP: Rp {$formattedDp}\n\n"
            . "Berikut saya lampirkan bukti transfer DP agar tanggal acara dapat segera diamankan. Terima kasih! 📅💌";

        $waUrl = $ownerCleanPhone ? "https://wa.me/{$ownerCleanPhone}?text=" . rawurlencode($waMessage) : null;

        return response()->json([
            'success' => true,
            'message' => 'Formulir Booking PENAPICT berhasil dikirim dan tersimpan di sistem!',
            'booking_id' => $booking->id,
            'uuid' => $booking->uuid,
            'client_name' => $clientName,
            'wa_url' => $waUrl,
        ]);
    }
}
