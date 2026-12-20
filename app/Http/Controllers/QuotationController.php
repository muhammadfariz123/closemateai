<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreQuotationRequest;
use App\Models\Booking;
use App\Models\Quotation;
use App\Models\User;
use App\Services\StudioHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuotationController extends Controller
{
    protected function getUser()
    {
        $user = auth()->user();
        return $user ? $user->getEffectiveOwner() : null;
    }

    public function getQuotations(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json([]);
        }

        $query = Quotation::where('user_id', $user->id);

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('q_no', 'like', "%{$s}%")
                  ->orWhere('client', 'like', "%{$s}%")
                  ->orWhere('phone', 'like', "%{$s}%")
                  ->orWhere('venue', 'like', "%{$s}%")
                  ->orWhere('status', 'like', "%{$s}%")
                  ->orWhere('tnc', 'like', "%{$s}%")
                  ->orWhere('internal_notes', 'like', "%{$s}%");
            });
        }

        return response()->json($query->orderBy('created_at', 'desc')->get());
    }

    /**
     * UI-05: Generate per-vendor sequential quotation number QT-YYYYMMDD-001
     */
    protected function generateQuotationNumber(int $ownerId): string
    {
        return DB::transaction(function () use ($ownerId) {
            $dateCode = now('Asia/Jakarta')->format('Ymd');
            $prefix = "QT-{$dateCode}-";

            $existing = Quotation::where('user_id', $ownerId)
                ->where('q_no', 'like', $prefix . '%')
                ->lockForUpdate()
                ->pluck('q_no');

            $maxSeq = 0;
            foreach ($existing as $num) {
                $parts = explode('-', (string) $num);
                $tail = end($parts);
                if (is_numeric($tail)) {
                    $maxSeq = max($maxSeq, (int) $tail);
                }
            }

            return $prefix . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
        });
    }

    public function addQuotation(StoreQuotationRequest $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
        }

        $data = $request->validated();
        $id = $data['id'] ?? null;

        $existing = null;
        if (!empty($id) && Str::isUuid((string) $id)) {
            $existing = Quotation::where('user_id', $user->id)->where('id', $id)->first();
            if (!$existing && Quotation::where('id', $id)->exists()) {
                return response()->json(['success' => false, 'error' => 'Penawaran tidak ditemukan'], 404);
            }
            if ($existing) {
                $this->authorize('update', $existing);
            }
            // BUG-05 & RT-10: Lock quotation read-only once approved by client (even if archived later)
            if ($existing && (strtolower((string) $existing->status) === 'disetujui' || !empty($existing->approved_at))) {
                return response()->json([
                    'success' => false,
                    'error' => 'Penawaran yang sudah disetujui klien bersifat terkunci (read-only) dan tidak dapat diubah.',
                ], 422);
            }
        }

        foreach (['event_date', 'valid_until'] as $dateField) {
            if (array_key_exists($dateField, $data) && trim((string) $data[$dateField]) === '') {
                $data[$dateField] = null;
            }
        }

        $actor = auth()->user();

        if ($existing) {
            $qNo = $existing->q_no;
            $qId = $existing->id;
        } else {
            $qId = Str::uuid()->toString();
            $qNo = $this->generateQuotationNumber($user->id);
        }

        $rawPhone = trim((string) ($data['phone'] ?? ''));
        if ($rawPhone !== '' && $rawPhone !== '-' && !StudioHelper::isValidPhone($rawPhone)) {
            return response()->json([
                'success' => false,
                'error' => 'Nomor WhatsApp tidak valid. Gunakan format 08... atau +62... (minimal 9 digit).',
            ], 422);
        }

        $status = in_array(($data['status'] ?? 'Draft'), ['Draft', 'Terkirim', 'Disetujui', 'Ditolak'], true)
            ? ($data['status'] ?? 'Draft')
            : 'Draft';

        $payload = [
            'user_id' => $user->id,
            'q_no' => $qNo,
            'client' => strip_tags(trim((string) ($data['client'] ?? ''))),
            'phone' => StudioHelper::normalizePhone($rawPhone),
            'venue' => strip_tags(trim((string) ($data['venue'] ?? ''))),
            'event_date' => $data['event_date'] ?? null,
            'valid_until' => $data['valid_until'] ?? null,
            'status' => $status,
            'items' => $data['items'] ?? [],
            'termins' => $data['termins'] ?? [],
            'grandTotal' => (float) ($data['grandTotal'] ?? 0),
            'discount' => (float) ($data['discount'] ?? 0),
            'tnc' => $data['tnc'] ?? null,
            'internal_notes' => strip_tags((string) ($data['internal_notes'] ?? '')),
        ];

        $quotation = Quotation::updateOrCreate(['id' => $qId], $payload);

        // BUG-09: Ensure quotation with phone also tracks/links a Lead in DB (Proposal Sent unless already Booked/Follow Up)
        $normalizedQuotePhone = StudioHelper::normalizePhone($quotation->phone ?? '');
        if ($normalizedQuotePhone !== '' && \Illuminate\Support\Facades\Schema::hasTable('chats')) {
            $existingChat = StudioHelper::findMatchingLeadForClient($user->id, $normalizedQuotePhone, $quotation->client);
            $items = is_array($quotation->items) ? $quotation->items : [];
            $firstPkg = !empty($items[0]['name']) ? strip_tags(trim((string) $items[0]['name'])) : null;
            if (!$existingChat) {
                \App\Models\Chat::create([
                    'user_id' => $user->id,
                    'client_name' => $quotation->client ?: 'Klien Baru',
                    'client_wa_number' => $normalizedQuotePhone,
                    'status' => $quotation->booking_id ? 'Booked' : 'Proposal Sent',
                    'lead_score' => 'Warm',
                    'package' => $firstPkg,
                    'event_date' => $quotation->event_date ? $quotation->event_date->format('Y-m-d') : null,
                    'location' => $quotation->venue ?: null,
                ]);
            } elseif (empty($existingChat->status) || $existingChat->status === 'New Inquiry') {
                $existingChat->status = $quotation->booking_id ? 'Booked' : 'Proposal Sent';
                if (empty($existingChat->package) && $firstPkg) $existingChat->package = $firstPkg;
                if (empty($existingChat->event_date) && $quotation->event_date) $existingChat->event_date = $quotation->event_date->format('Y-m-d');
                if (empty($existingChat->location) && !empty($quotation->venue)) $existingChat->location = $quotation->venue;
                $existingChat->save();
            }
        }

        StudioHelper::logActivity(
            $user->id,
            $existing ? 'quotation_updated' : 'quotation_created',
            $existing ? 'Penawaran Diperbarui' : 'Penawaran Baru Dibuat',
            "{$quotation->q_no} untuk {$quotation->client} (" . $quotation->status . ")",
            'fa-solid fa-file-contract',
            'blue',
            'Quotation',
            (string) $quotation->id,
            $actor?->name
        );

        return response()->json($quotation);
    }

    public function deleteQuotation($id)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false], 401);
        }

        $quotation = Str::isUuid((string) $id)
            ? Quotation::where('user_id', $user->id)->where('id', $id)->first()
            : null;
        if (!$quotation) {
            return response()->json(['success' => false, 'error' => 'Penawaran tidak ditemukan'], 404);
        }
        $this->authorize('delete', $quotation);
        $clientName = $quotation->client;
        $qNo = $quotation->q_no ?: (string) $quotation->id;

        $hasConvertedBooking = !empty($quotation->booking_id)
            || Booking::where('user_id', $user->id)->where('quotation_id', $quotation->id)->exists();

        // RT-15 & RT-10: Approved or converted quotations cannot be deleted; archive them instead
        if (strtolower((string) $quotation->status) === 'disetujui' || !empty($quotation->approved_at) || $hasConvertedBooking) {
            return response()->json([
                'success' => false,
                'error' => 'Penawaran yang sudah disetujui atau dikonversi menjadi booking tidak boleh dihapus. Silakan arsipkan saja.',
            ], 422);
        }

        // Detach any residual booking reference without ever deleting bookings
        Booking::where('user_id', $user->id)
            ->where('quotation_id', $quotation->id)
            ->update(['quotation_id' => null]);

        $quotation->delete();

        StudioHelper::markActivitySubjectDeleted($user->id, 'Quotation', (string) $id);
        StudioHelper::logActivity(
            $user->id,
            'quotation_deleted',
            'Penawaran Dihapus',
            "Menghapus penawaran {$qNo} ({$clientName})",
            'fa-regular fa-trash-can',
            'red',
            'Quotation',
            (string) $id,
            auth()->user()?->name
        );

        return response()->json(['success' => true]);
    }

    /**
     * RT-15: Archive quotation safely without touching converted bookings
     */
    public function archiveQuotation($id)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false], 401);
        }

        $quotation = Str::isUuid((string) $id)
            ? Quotation::where('user_id', $user->id)->where('id', $id)->first()
            : null;
        if (!$quotation) {
            return response()->json(['success' => false, 'error' => 'Penawaran tidak ditemukan'], 404);
        }
        $this->authorize('update', $quotation);

        $quotation->status = 'Arsip';
        $quotation->save();

        StudioHelper::logActivity(
            $user->id,
            'quotation_archived',
            'Penawaran Diarsipkan',
            "Mengarsipkan penawaran {$quotation->q_no} ({$quotation->client})",
            'fa-solid fa-box-archive',
            'gray',
            'Quotation',
            (string) $quotation->id,
            auth()->user()?->name
        );

        return response()->json(['success' => true, 'quotation' => $quotation]);
    }

    /**
     * BUG-05 & SEC-05 & RT-19: Draft quotations return 404; guard UUID before querying id.
     */
    public function showPublic($id)
    {
        $quotation = Quotation::where('public_token', $id)->first();
        if (!$quotation && Str::isUuid((string) $id)) {
            $quotation = Quotation::where('id', $id)->first();
        }

        if (!$quotation || strtolower((string) $quotation->status) === 'draft') {
            abort(404, 'Penawaran belum tersedia atau masih berstatus Draft.');
        }

        $owner = User::find($quotation->user_id);
        return view('public_quotation', compact('quotation', 'owner'));
    }

    /**
     * BUG-05 & RT-19: Only Terkirim quotations can be approved; guard UUID before querying id.
     */
    public function approveQuotation(Request $request, $id)
    {
        $quotation = Quotation::where('public_token', $id)->first();
        if (!$quotation && Str::isUuid((string) $id)) {
            $quotation = Quotation::where('id', $id)->first();
        }
        if (!$quotation) {
            abort(404, 'Penawaran tidak ditemukan.');
        }

        if (strtolower((string) $quotation->status) === 'draft') {
            abort(404, 'Penawaran belum dikirim.');
        }

        if ($quotation->status === 'Disetujui') {
            return response()->json([
                'success' => false,
                'error' => 'Penawaran ini sudah disetujui sebelumnya.',
            ], 422);
        }

        if ($quotation->status !== 'Terkirim') {
            return response()->json([
                'success' => false,
                'error' => 'Hanya penawaran berstatus Terkirim yang dapat disetujui.',
            ], 422);
        }

        $validated = $request->validate([
            'approved_by_name' => 'required|string|max:100',
        ], [
            'approved_by_name.required' => 'Harap isi nama lengkap Anda untuk konfirmasi persetujuan.',
        ]);

        $approverName = strip_tags(trim($validated['approved_by_name']));

        $quotation->status = 'Disetujui';
        $quotation->approved_at = now();
        $quotation->approved_by_name = $approverName;
        $quotation->approved_ip = StudioHelper::getRealClientIp($request);
        $quotation->save();

        StudioHelper::logActivity(
            $quotation->user_id,
            'quotation_approved',
            'Penawaran Disetujui Klien',
            "{$quotation->q_no} disetujui oleh {$approverName} (IP: " . $quotation->approved_ip . ")",
            'fa-solid fa-circle-check',
            'green',
            'Quotation',
            (string) $quotation->id,
            $approverName
        );

        return response()->json([
            'success' => true,
            'message' => 'Penawaran berhasil disetujui.',
            'approved_at' => $quotation->approved_at?->toIso8601String(),
            'approved_by_name' => $quotation->approved_by_name,
        ]);
    }

    /**
     * BUG-14: Explicit Convert to Booking endpoint
     */
    public function convertToBooking(Request $request, $id)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
        }

        $quotation = Str::isUuid((string) $id)
            ? Quotation::where('user_id', $user->id)->where('id', $id)->first()
            : null;
        if (!$quotation) {
            return response()->json(['success' => false, 'error' => 'Penawaran tidak ditemukan'], 404);
        }
        $this->authorize('update', $quotation);

        if ($quotation->booking_id) {
            $existing = Booking::where('user_id', $user->id)->find($quotation->booking_id);
            if ($existing) {
                $lead = StudioHelper::syncLeadForBooking($user->id, $existing);
                return response()->json([
                    'success' => true,
                    'already_converted' => true,
                    'booking' => $existing,
                    'lead' => $lead,
                ]);
            }
        }

        // RT-10: Only Disetujui quotations may be converted to Booking
        if (strtolower((string) $quotation->status) !== 'disetujui') {
            return response()->json([
                'success' => false,
                'error' => 'Penawaran harus berstatus Disetujui terlebih dahulu sebelum dapat dikonversi menjadi Booking.',
            ], 422);
        }

        $items = is_array($quotation->items) ? $quotation->items : [];
        $mainPkgName = !empty($items[0]['name']) ? strip_tags(trim((string) $items[0]['name'])) : 'Paket Penawaran';
        $mainPkgQty = !empty($items[0]) ? max(1, (int) ($items[0]['qty'] ?? 1)) : 1;
        $mainPkgPrice = !empty($items[0]) ? (float) ($items[0]['harga'] ?? ($items[0]['price'] ?? 0)) : 0.0;

        $extraAddons = [];
        for ($i = 1; $i < count($items); $i++) {
            $item = $items[$i];
            $extraAddons[] = [
                'name' => strip_tags(trim((string) ($item['name'] ?? 'Add-on'))),
                'price' => (float) ($item['harga'] ?? ($item['price'] ?? 0)),
                'qty' => max(1, (int) ($item['qty'] ?? 1)),
            ];
        }

        $grandTotal = (float) ($quotation->grandTotal ?? 0);
        if ($mainPkgPrice <= 0 && empty($extraAddons) && $grandTotal > 0) {
            $mainPkgPrice = $grandTotal;
            $mainPkgQty = 1;
        }
        $dpPct = (float) ($user->dp_percentage ?? 20);
        $dpRequired = round($grandTotal * ($dpPct / 100));

        $booking = Booking::create([
            'user_id' => $user->id,
            'quotation_id' => $quotation->id,
            'client_name' => strip_tags(trim((string) ($quotation->client ?: 'Klien Baru'))),
            'client_wa_number' => StudioHelper::normalizePhone($quotation->phone ?? ''),
            'event_date' => $quotation->event_date,
            'package_name' => $mainPkgName,
            'package_price' => $mainPkgPrice,
            'package_qty' => $mainPkgQty,
            'discount' => (float) ($quotation->discount ?? 0),
            'total_income' => $grandTotal,
            'dp_required' => $dpRequired,
            'dp_amount' => $dpRequired,
            'total_dp' => 0,
            'paid_amount' => 0,
            'payment_status' => 'Menunggu DP',
            'production_status' => 'Pre-Event',
            'client_address' => strip_tags((string) ($quotation->venue ?? '')),
            'lead_source' => 'Quotation Penawaran',
            'source' => 'Quotation Penawaran',
            'notes' => 'Dikonversi dari penawaran ' . $quotation->q_no,
            'addons' => $extraAddons,
        ]);

        $lead = StudioHelper::syncLeadForBooking($user->id, $booking);

        $quotation->booking_id = $booking->id;
        if ($quotation->status === 'Draft') {
            $quotation->status = 'Terkirim';
        }
        $quotation->save();

        StudioHelper::logActivity(
            $user->id,
            'quotation_converted',
            'Penawaran Dikonversi ke Booking',
            "{$quotation->q_no} dikonversi menjadi Booking #{$booking->id} ({$booking->client_name})",
            'fa-solid fa-calendar-check',
            'green',
            'Booking',
            (string) $booking->id,
            auth()->user()?->name
        );

        return response()->json([
            'success' => true,
            'booking' => $booking,
            'quotation' => $quotation,
            'lead' => $lead,
        ]);
    }
}
