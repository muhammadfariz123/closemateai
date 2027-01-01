<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\StudioPackage;
use App\Services\StudioHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    protected function getUser()
    {
        $user = auth()->user();
        return $user ? $user->getEffectiveOwner() : null;
    }

    protected function ensureSchemaReady()
    {
        static $ready = false;
        if ($ready) {
            return;
        }
        $ready = true;
    }

    public function getBookings()
    {
        $this->ensureSchemaReady();

        try {
            $actor = auth()->user();
            $user = $this->getUser();
            if (!$user || !$actor) {
                return response()->json([]);
            }

            $hideFinancialMargins = $actor->isAdminCs() || $actor->isProduction();
            $bookings = Booking::where('user_id', $user->id)
                ->with('crewAssignments')
                ->orderBy('created_at', 'desc')
                ->get();

            $result = $bookings->map(function ($b) use ($hideFinancialMargins) {
                $changed = false;
                if (empty($b->uuid)) {
                    $b->uuid = (string) Str::uuid();
                    $changed = true;
                }
                if (empty($b->public_progress_token)) {
                    $b->public_progress_token = Str::random(32);
                    $changed = true;
                }
                if (empty($b->public_review_token)) {
                    $b->public_review_token = Str::random(32);
                    $changed = true;
                }
                if ($changed) {
                    $b->save();
                }

                // BUG-07: Uniform BookingProfit calculation shared across Booking, Workspace, Finance, and Package Analytics
                $profitCalc = \App\Services\BookingProfit::calculate($b);
                $arr = $b->toArray();
                $arr['event_date'] = $b->event_date ? Carbon::parse($b->event_date)->format('Y-m-d') : null;
                $arr['ops_cost'] = $profitCalc['ops_cost'];
                $arr['recorded_expenses_total'] = $profitCalc['linked_expenses'];
                $arr['package_hpp'] = $profitCalc['package_hpp'];
                $arr['total_cost'] = $profitCalc['total_cost'];
                $arr['total_operational_cost'] = $profitCalc['total_cost'];
                $arr['net_profit'] = $profitCalc['net_profit'];
                $arr['margin_pct'] = $profitCalc['margin_pct'];
                $arr['pelunasan_due_date'] = $b->event_date
                    ? Carbon::parse($b->event_date)->subDays((int) ($this->getUser()->pelunasan_days ?? 7))->format('Y-m-d')
                    : null;

                // RBAC: Admin CS & Divisi Produksi must not receive cost/profit margins
                if ($hideFinancialMargins) {
                    foreach ([
                        'ops_cost', 'total_cost', 'total_operational_cost', 'net_profit', 'margin_pct', 'total_income',
                        'recorded_expenses_total', 'package_hpp', 'operational_costs',
                        'cost_crew_foto', 'cost_cetak_4r', 'cost_packaging', 'cost_album',
                        'cost_cetak_jumbo', 'cost_crew_cinema', 'laba_cinema',
                        'cost_crew_liputan', 'laba_liputan', 'cost_crew_konten', 'laba_konten',
                        'sales_fee', 'crew_fee_details', 'crew_assignments',
                    ] as $sensitive) {
                        unset($arr[$sensitive]);
                    }
                } elseif (\Illuminate\Support\Facades\Schema::hasTable('booking_crew_assignments')) {
                    $arr['crew_assignments'] = $b->crewAssignments->map(fn ($a) => [
                        'uuid' => $a->uuid,
                        'crew_name' => $a->crew_name,
                        'role' => $a->role,
                        'standard_fee' => (float) $a->standard_fee,
                        'custom_fee' => $a->custom_fee !== null ? (float) $a->custom_fee : null,
                        'effective_fee' => (float) $a->effective_fee,
                    ])->values();
                }

                return $arr;
            });

            return response()->json($result);
        } catch (\Throwable $e) {
            Log::error('getBookings error: ' . $e->getMessage());
            return response()->json([]);
        }
    }

    public function addBooking(Request $request)
    {
        $this->ensureSchemaReady();

        try {
            $actor = auth()->user();
            $user = $this->getUser();
            if (!$user || !$actor) {
                return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
            }

            $isExisting = false;
            $oldPaymentStatus = null;
            $oldProductionStatus = null;
            $oldProductionDeadline = null;
            if ($request->has('id') && $request->input('id')) {
                $booking = Booking::findForOwner($user->id, $request->input('id'));
                if (!$booking) {
                    return response()->json(['success' => false, 'error' => 'Booking not found'], 404);
                }
                $this->authorize('update', $booking);
                $isExisting = true;
                $oldPaymentStatus = $booking->payment_status;
                $oldProductionStatus = $booking->production_status;
                $oldProductionDeadline = $booking->production_deadline;
            } elseif ($request->has('quotation_id') && $request->input('quotation_id')) {
                $booking = Booking::where('user_id', $user->id)
                    ->where('quotation_id', $request->input('quotation_id'))
                    ->first();
                if (!$booking) {
                    $booking = new Booking();
                    $booking->user_id = $user->id;
                } else {
                    $isExisting = true;
                    $oldPaymentStatus = $booking->payment_status;
                    $oldProductionStatus = $booking->production_status;
                    $oldProductionDeadline = $booking->production_deadline;
                }
            } else {
                $booking = new Booking();
                $booking->user_id = $user->id;
            }

            // Divisi Produksi can only update production status/tracks/deadline/result_link
            if ($actor->isProduction()) {
                $fields = ['production_status', 'result_link', 'team_members', 'notes', 'production_deadline', 'production_tracks'];
            } else {
                $fields = [
                    'business_unit', 'quotation_id', 'lead_id', 'client_name', 'client_wa_number', 'client_address', 'event_date',
                    'start_time', 'end_time', 'package_name', 'addon_package', 'package_price', 'package_qty',
                    'paid_amount', 'discount', 'addons', 'operational_costs', 'total_income',
                    'total_operational_cost', 'net_profit', 'payment_date', 'payment_status',
                    'production_status', 'result_link', 'team_members', 'notes', 'production_deadline',
                    'production_tracks',
                    'groom_name', 'bride_name', 'parents_name',
                    'akad_time', 'reception_time',
                    'event_address', 'maps_link',
                    'client_email', 'client_instagram',
                    'vendor_mua', 'vendor_henna', 'vendor_busana', 'vendor_hiburan',
                    'vendor_mc', 'vendor_dekorasi', 'vendor_wo',
                    'sort_foto', 'dp_amount', 'dp_required', 'transport_cost', 'total_dp',
                    'source', 'lead_source', 'chat_id',
                    'marketing_name',
                    'cost_crew_foto', 'cost_cetak_4r', 'print_4r_item', 'cost_packaging', 'cost_album',
                    'cost_cetak_jumbo', 'print_jumbo_item', 'cost_crew_cinema', 'laba_cinema',
                    'cost_crew_liputan', 'laba_liputan', 'cost_crew_konten', 'laba_konten',
                    'sales_fee', 'crew_fee_details', 'package_features', 'extras_detail', 'extras_amount',
                ];
            }

            // BUG-16: Server validation for production_tracks
            if ($request->has('production_tracks') && is_array($request->input('production_tracks'))) {
                $eventDateCheck = $request->input('event_date') ?: $booking->event_date;
                foreach ($request->input('production_tracks') as $tIdx => $track) {
                    $cat = trim((string) ($track['category'] ?? ($track['title'] ?? '')));
                    $pic = trim((string) ($track['pic'] ?? ($track['pic_name'] ?? '')));
                    $dl = trim((string) ($track['deadline'] ?? ($track['deadline_task'] ?? '')));
                    if ($cat === '' || $pic === '' || $dl === '') {
                        return response()->json([
                            'success' => false,
                            'error' => 'Kategori, PIC, dan Deadline wajib diisi untuk setiap task produksi.',
                        ], 422);
                    }
                    if ($eventDateCheck) {
                        try {
                            if (Carbon::parse($dl)->lt(Carbon::parse($eventDateCheck))) {
                                return response()->json([
                                    'success' => false,
                                    'error' => 'Deadline produksi tidak boleh sebelum tanggal acara.',
                                ], 422);
                            }
                        } catch (\Throwable $e) {
                            return response()->json(['success' => false, 'error' => 'Format tanggal deadline tidak valid.'], 422);
                        }
                    }
                }
            }

            $numericFields = [
                'package_price', 'package_qty', 'paid_amount', 'discount', 'extras_amount',
                'total_income', 'total_operational_cost', 'net_profit',
                'dp_amount', 'dp_required', 'transport_cost', 'total_dp',
                'cost_crew_foto', 'cost_cetak_4r', 'cost_packaging', 'cost_album',
                'cost_cetak_jumbo', 'cost_crew_cinema', 'laba_cinema',
                'cost_crew_liputan', 'laba_liputan', 'cost_crew_konten', 'laba_konten',
                'sales_fee',
            ];

            $dateOrTimeFields = [
                'event_date', 'payment_date', 'start_time', 'end_time',
                'akad_time', 'reception_time', 'production_deadline',
            ];

            $stripTagFields = [
                'client_name', 'client_address', 'package_name', 'notes',
                'groom_name', 'bride_name', 'parents_name', 'event_address',
                'client_instagram', 'marketing_name', 'lead_source', 'source',
            ];

            $existingColumns = Schema::getColumnListing('bookings');

            // Preserve payment table truth when updating an existing booking unless Finance/Owner explicitly adjusts initial paid_amount when no Payment rows exist
            $hasPaymentRows = $isExisting && Payment::where('user_id', $user->id)->where('booking_id', $booking->id)->exists();

            foreach ($fields as $field) {
                if (!$request->has($field)) {
                    continue;
                }
                if (!empty($existingColumns) && !in_array($field, $existingColumns)) {
                    continue;
                }
                if ($hasPaymentRows && in_array($field, ['paid_amount', 'payment_status'], true)) {
                    continue;
                }
                if ($actor->isAdminCs() && in_array($field, ['net_profit', 'total_operational_cost', 'operational_costs', 'cost_crew_foto', 'cost_cetak_4r', 'cost_packaging', 'cost_album', 'cost_cetak_jumbo', 'cost_crew_cinema', 'laba_cinema', 'cost_crew_liputan', 'laba_liputan', 'cost_crew_konten', 'laba_konten', 'sales_fee'], true)) {
                    continue;
                }

                $val = $request->input($field);
                if (in_array($field, $numericFields, true) && $val !== null) {
                    if (is_numeric($val)) {
                        $val = (float) $val;
                    } elseif (is_string($val)) {
                        $cleaned = preg_replace('/[^0-9.-]/', '', $val);
                        $val = is_numeric($cleaned) ? (float) $cleaned : 0;
                    } else {
                        $val = 0;
                    }
                } elseif (in_array($field, $dateOrTimeFields, true)) {
                    if (empty($val) || (is_string($val) && trim($val) === '')) {
                        $val = null;
                    }
                } elseif (in_array($field, $stripTagFields, true) && is_string($val)) {
                    $val = strip_tags(trim($val));
                }

                if ($field === 'client_wa_number' && is_string($val)) {
                    $rawWa = trim($val);
                    if ($rawWa !== '' && $rawWa !== '-' && !StudioHelper::isValidPhone($rawWa)) {
                        return response()->json([
                            'success' => false,
                            'error' => 'Nomor WhatsApp tidak valid. Gunakan format 08... atau +62... (minimal 9 digit).',
                        ], 422);
                    }
                    $normalized = StudioHelper::normalizePhone($rawWa);
                    $val = $normalized !== '' ? $normalized : '-';
                }

                if ($field === 'payment_status' && (empty($val) || (is_string($val) && trim($val) === ''))) {
                    $val = 'Menunggu DP';
                }
                if ($field === 'production_status' && (empty($val) || (is_string($val) && trim($val) === ''))) {
                    $val = 'Pre-Event';
                }

                $booking->{$field} = $val;
            }

            if (empty($booking->package_name)) {
                $booking->package_name = 'Paket Studio Reguler';
            }
            if ((empty($booking->package_price) || $booking->package_price == 0)) {
                $matchedPkg = StudioPackage::where('user_id', $user->id)->where('name', $booking->package_name)->first();
                if ($matchedPkg && $matchedPkg->price > 0) {
                    $booking->package_price = (float) $matchedPkg->price;
                }
            }

            // RT-16: Enforce mandatory client_name, event_date, and package_price > 0 for booking saves
            $isPartialProductionPatch = $isExisting && ($actor->isProduction() || $request->has('production_tracks'));
            if (!$isPartialProductionPatch) {
                $trimmedClientName = trim((string) ($booking->client_name ?? ''));
                if ($trimmedClientName === '') {
                    return response()->json([
                        'success' => false,
                        'error' => 'Nama klien wajib diisi.',
                    ], 422);
                }
                if (empty($booking->event_date)) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Tanggal acara wajib diisi.',
                    ], 422);
                }
                if ((float) ($booking->package_price ?? 0) <= 0) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Harga paket harus lebih dari Rp 0.',
                    ], 422);
                }
            }

            if (empty($booking->lead_source)) {
                $booking->lead_source = 'Chat WhatsApp';
            }
            if (empty($booking->source)) {
                $booking->source = $booking->lead_source;
            }
            if (empty($booking->client_wa_number)) {
                $booking->client_wa_number = '-';
            }
            if (empty($booking->production_status)) {
                $booking->production_status = 'Pre-Event';
            }

            if (empty($booking->business_unit)) {
                $booking->business_unit = 'Penapict';
            } else {
                $booking->business_unit = \App\Services\PenaplusReportService::normalizeUnit($booking->business_unit);
                if ($booking->business_unit === 'all') {
                    $booking->business_unit = 'Penapict';
                }
            }

            // Sync extras_amount from extras_detail if not explicitly set
            if (!$request->has('extras_amount') && is_array($booking->extras_detail)) {
                $booking->extras_amount = \App\Services\PenaplusReportService::extractExtrasAmount($booking);
            }

            // Auto-calculate print HPP from StudioPackage print_composition when package matches and manual cost is 0
            if (!$actor->isAdminCs() && !$actor->isProduction()) {
                $matchedPkgComp = StudioPackage::where('user_id', $user->id)
                    ->whereRaw('LOWER(name) = ?', [strtolower(trim((string) $booking->package_name))])
                    ->first();
                if ($matchedPkgComp && is_array($matchedPkgComp->print_composition)) {
                    $periodM = $booking->event_date ? Carbon::parse($booking->event_date)->format('Y-m') : Carbon::now('Asia/Jakarta')->format('Y-m');
                    $prices = \App\Services\PenaplusReportService::getPrintPricesForPeriod($user->id, $booking->business_unit, $periodM);
                    $compCalc = \App\Services\PenaplusReportService::computePrintCostsFromComposition($matchedPkgComp->print_composition, $prices);
                    if ((float) ($booking->cost_cetak_4r ?? 0) <= 0 && $compCalc['cetak_4r'] > 0) {
                        $booking->cost_cetak_4r = $compCalc['cetak_4r'];
                    }
                    if ((float) ($booking->cost_cetak_jumbo ?? 0) <= 0 && $compCalc['cetak_jumbo'] > 0) {
                        $booking->cost_cetak_jumbo = $compCalc['cetak_jumbo'];
                    }
                    if (empty($booking->print_4r_item) && !empty($matchedPkgComp->print_composition['item_4r_label'])) {
                        $booking->print_4r_item = $matchedPkgComp->print_composition['item_4r_label'];
                    }
                    if (empty($booking->print_jumbo_item) && !empty($matchedPkgComp->print_composition['item_jumbo_label'])) {
                        $booking->print_jumbo_item = $matchedPkgComp->print_composition['item_jumbo_label'];
                    }
                }
            }

            // BUG-07: Store ONLY booking's own ops_cost in bookings.total_operational_cost (never bake linked_expenses into DB column)
            $profitCalc = \App\Services\BookingProfit::calculate($booking);
            $booking->total_income = $profitCalc['gross'];
            $booking->total_operational_cost = $profitCalc['ops_cost'];
            $booking->net_profit = $profitCalc['net_profit'];

            // RT-09: Calculate dp_required from Settings dp_percentage and apply unified payment_status rule
            $dpPct = (float) ($user->dp_percentage ?? 20);
            $computedDpReq = round($profitCalc['gross'] * ($dpPct / 100));
            if ((float) ($booking->dp_required ?? 0) <= 0) {
                $booking->dp_required = $computedDpReq;
            }
            if ((float) ($booking->dp_amount ?? 0) <= 0) {
                $booking->dp_amount = $booking->dp_required;
            }
            if (!$hasPaymentRows) {
                $paidNow = (float) ($booking->paid_amount ?? 0);
                if ($paidNow <= 0) {
                    $booking->payment_status = 'Menunggu DP';
                } elseif ($profitCalc['gross'] > 0 && $paidNow >= $profitCalc['gross']) {
                    $booking->payment_status = 'Lunas';
                } else {
                    $booking->payment_status = 'DP 1';
                }
            }

            $booking->save();

            // PENAPLUS (3): Save crew assignments & auto-sum role fees into booking HPP
            if (!$actor->isAdminCs() && !$actor->isProduction() && $request->has('crew_assignments') && is_array($request->input('crew_assignments')) && Schema::hasTable('booking_crew_assignments')) {
                \App\Models\BookingCrewAssignment::where('user_id', $user->id)->where('booking_id', $booking->id)->delete();
                $roleTotals = ['foto' => 0.0, 'cinema' => 0.0, 'liputan' => 0.0, 'konten' => 0.0];
                foreach ($request->input('crew_assignments') as $asg) {
                    $cName = strip_tags(trim((string) ($asg['crew_name'] ?? '')));
                    $cRole = strip_tags(trim((string) ($asg['role'] ?? 'Fotografer'))) ?: 'Fotografer';
                    if ($cName === '') {
                        continue;
                    }
                    $stdFee = isset($asg['standard_fee']) && is_numeric($asg['standard_fee']) ? (float) $asg['standard_fee'] : null;
                    if ($stdFee === null && Schema::hasTable('crew_fee_tariffs')) {
                        $tariff = \App\Models\CrewFeeTariff::where('user_id', $user->id)
                            ->whereRaw('LOWER(crew_name) = ?', [strtolower($cName)])
                            ->first();
                        $stdFee = $tariff ? (float) $tariff->standard_fee : 0.0;
                    }
                    $stdFee = $stdFee ?? 0.0;
                    $custFee = (isset($asg['custom_fee']) && $asg['custom_fee'] !== '' && $asg['custom_fee'] !== null)
                        ? (float) $asg['custom_fee']
                        : null;
                    $effFee = $custFee !== null ? $custFee : $stdFee;

                    \App\Models\BookingCrewAssignment::create([
                        'user_id' => $user->id,
                        'booking_id' => $booking->id,
                        'business_unit' => $booking->business_unit ?: 'Penapict',
                        'crew_name' => $cName,
                        'role' => $cRole,
                        'standard_fee' => $stdFee,
                        'custom_fee' => $custFee,
                        'effective_fee' => $effFee,
                    ]);

                    $rLow = strtolower($cRole);
                    if (str_contains($rLow, 'cinema')) {
                        $roleTotals['cinema'] += $effFee;
                    } elseif (str_contains($rLow, 'liputan')) {
                        $roleTotals['liputan'] += $effFee;
                    } elseif (str_contains($rLow, 'konten') || str_contains($rLow, 'content') || str_contains($rLow, 'wcc')) {
                        $roleTotals['konten'] += $effFee;
                    } else {
                        $roleTotals['foto'] += $effFee;
                    }
                }

                $booking->cost_crew_foto = $roleTotals['foto'];
                $booking->cost_crew_cinema = $roleTotals['cinema'];
                $booking->cost_crew_liputan = $roleTotals['liputan'];
                $booking->cost_crew_konten = $roleTotals['konten'];
                $profitRecalc = \App\Services\BookingProfit::calculate($booking);
                $booking->total_operational_cost = $profitRecalc['ops_cost'];
                $booking->net_profit = $profitRecalc['net_profit'];
                $booking->save();
            }

            if ($isExisting && $hasPaymentRows) {
                $booking = StudioHelper::syncPaymentsForBooking($user->id, $booking->id) ?: $booking;
            } elseif (!$hasPaymentRows && (float) $booking->paid_amount > 0 && !Payment::where('user_id', $user->id)->where('booking_id', $booking->id)->exists()) {
                // BUG-01: Create initial Payment row if manual booking created with paid_amount > 0 and no Payment rows yet
                Payment::create([
                    'user_id' => $user->id,
                    'booking_id' => $booking->id,
                    'amount' => (float) $booking->paid_amount,
                    'payment_date' => $booking->payment_date ?: Carbon::now('Asia/Jakarta')->toDateString(),
                    'method' => 'Transfer Bank',
                    'note' => $booking->payment_status === 'Lunas' ? 'Pembayaran Lunas Awal' : 'Pembayaran DP Awal',
                    'recorded_by' => $actor->name,
                ]);
                $booking = StudioHelper::syncPaymentsForBooking($user->id, $booking->id) ?: $booking;
            }

            // BUG-09 & Bidirectional Identity Sync: Update linked Lead & Invoices (without altering Payment records)
            StudioHelper::syncLeadForBooking($user->id, $booking, $isExisting && !$actor->isProduction());
            if ($isExisting && !$actor->isProduction()) {
                StudioHelper::syncLinkedInvoicesFromBooking($user->id, $booking);
            }

            $isProductionUpdate = $isExisting && (
                $request->has('production_tracks')
                || ($request->has('production_status') && $booking->production_status !== $oldProductionStatus)
                || ($request->has('production_deadline') && (string) $booking->production_deadline !== (string) $oldProductionDeadline)
            );
            $activityType = $isProductionUpdate ? 'production_updated' : ($isExisting ? 'booking_updated' : 'booking_created');
            $activityTitle = $isProductionUpdate
                ? "Progres Produksi Diperbarui: {$booking->client_name}"
                : ($isExisting ? "Booking Diperbarui: {$booking->client_name}" : "Booking Baru: {$booking->client_name}");
            $activityDesc = $isProductionUpdate
                ? "Memperbarui progres/track produksi {$booking->client_name} (Status: {$booking->production_status})"
                : (($isExisting ? 'Memperbarui' : 'Menambahkan') . " booking {$booking->client_name} ({$booking->package_name})");
            if ($isExisting && $oldPaymentStatus && $booking->payment_status !== $oldPaymentStatus) {
                $activityDesc .= " | Status pembayaran: {$oldPaymentStatus} → {$booking->payment_status}";
            }

            StudioHelper::logActivity(
                $user->id,
                $activityType,
                $activityTitle,
                $activityDesc,
                $isProductionUpdate ? 'fa-solid fa-clapperboard' : 'fa-regular fa-calendar-check',
                $isProductionUpdate ? 'orange' : ($isExisting ? 'blue' : 'purple'),
                'Booking',
                (string) $booking->id,
                $actor->name
            );

            return response()->json(['success' => true, 'booking' => $booking]);
        } catch (\Throwable $e) {
            Log::error('addBooking error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Terjadi kesalahan saat menyimpan booking. Silakan coba lagi.'], 500);
        }
    }

    /**
     * BUG-04: Verify DP transfer for public/WA booking (Owner & Finance only)
     */
    public function verifyDp(Request $request, $id)
    {
        $actor = auth()->user();
        $user = $this->getUser();
        if (!$user || !$actor || (!$actor->isOwner() && !$actor->isFinance())) {
            return response()->json(['success' => false, 'error' => 'Hanya Owner atau Finance yang dapat memverifikasi DP.'], 403);
        }

        $booking = Booking::findForOwner($user->id, $id);
        if (!$booking) {
            return response()->json(['success' => false, 'error' => 'Booking tidak ditemukan.'], 404);
        }
        $this->authorize('verifyDp', $booking);

        $amount = (float) ($request->input('amount') ?: ($booking->dp_required ?: $booking->dp_amount));
        if ($amount <= 0) {
            $dpPct = (float) ($user->dp_percentage ?? 20);
            $amount = round(((float) $booking->package_price) * ($dpPct / 100));
        }

        if ($amount <= 0) {
            return response()->json(['success' => false, 'error' => 'Nominal DP yang diverifikasi harus lebih dari Rp 0.'], 422);
        }

        $method = strip_tags((string) $request->input('method', 'Transfer Bank'));

        DB::transaction(function () use ($request, $user, $actor, $booking, $amount, $method) {
            $paymentPayload = [
                'user_id' => $user->id,
                'booking_id' => $booking->id,
                'amount' => $amount,
                'payment_date' => Carbon::now('Asia/Jakarta')->toDateString(),
                'method' => $method,
                'note' => 'Verifikasi DP Transfer Klien',
                'recorded_by' => $actor->name,
            ];
            if (Schema::hasColumn('payments', 'proof_url') && !empty($booking->dp_proof_url)) {
                $paymentPayload['proof_url'] = $booking->dp_proof_url;
            }
            Payment::create($paymentPayload);
            if (Schema::hasColumn('bookings', 'verified_by')) {
                $booking->verified_by = $actor->name;
            }
            if (Schema::hasColumn('bookings', 'verified_at')) {
                $booking->verified_at = Carbon::now('Asia/Jakarta');
            }
            $booking->save();

            // PENAPLUS (3): Save crew assignments & auto-sum role fees into booking HPP
            if (!$actor->isAdminCs() && !$actor->isProduction() && $request->has('crew_assignments') && is_array($request->input('crew_assignments')) && Schema::hasTable('booking_crew_assignments')) {
                \App\Models\BookingCrewAssignment::where('user_id', $user->id)->where('booking_id', $booking->id)->delete();
                $roleTotals = ['foto' => 0.0, 'cinema' => 0.0, 'liputan' => 0.0, 'konten' => 0.0];
                foreach ($request->input('crew_assignments') as $asg) {
                    $cName = strip_tags(trim((string) ($asg['crew_name'] ?? '')));
                    $cRole = strip_tags(trim((string) ($asg['role'] ?? 'Fotografer'))) ?: 'Fotografer';
                    if ($cName === '') {
                        continue;
                    }
                    $stdFee = isset($asg['standard_fee']) && is_numeric($asg['standard_fee']) ? (float) $asg['standard_fee'] : null;
                    if ($stdFee === null && Schema::hasTable('crew_fee_tariffs')) {
                        $tariff = \App\Models\CrewFeeTariff::where('user_id', $user->id)
                            ->whereRaw('LOWER(crew_name) = ?', [strtolower($cName)])
                            ->first();
                        $stdFee = $tariff ? (float) $tariff->standard_fee : 0.0;
                    }
                    $stdFee = $stdFee ?? 0.0;
                    $custFee = (isset($asg['custom_fee']) && $asg['custom_fee'] !== '' && $asg['custom_fee'] !== null)
                        ? (float) $asg['custom_fee']
                        : null;
                    $effFee = $custFee !== null ? $custFee : $stdFee;

                    \App\Models\BookingCrewAssignment::create([
                        'user_id' => $user->id,
                        'booking_id' => $booking->id,
                        'business_unit' => $booking->business_unit ?: 'Penapict',
                        'crew_name' => $cName,
                        'role' => $cRole,
                        'standard_fee' => $stdFee,
                        'custom_fee' => $custFee,
                        'effective_fee' => $effFee,
                    ]);

                    $rLow = strtolower($cRole);
                    if (str_contains($rLow, 'cinema')) {
                        $roleTotals['cinema'] += $effFee;
                    } elseif (str_contains($rLow, 'liputan')) {
                        $roleTotals['liputan'] += $effFee;
                    } elseif (str_contains($rLow, 'konten') || str_contains($rLow, 'content') || str_contains($rLow, 'wcc')) {
                        $roleTotals['konten'] += $effFee;
                    } else {
                        $roleTotals['foto'] += $effFee;
                    }
                }

                $booking->cost_crew_foto = $roleTotals['foto'];
                $booking->cost_crew_cinema = $roleTotals['cinema'];
                $booking->cost_crew_liputan = $roleTotals['liputan'];
                $booking->cost_crew_konten = $roleTotals['konten'];
                $profitRecalc = \App\Services\BookingProfit::calculate($booking);
                $booking->total_operational_cost = $profitRecalc['ops_cost'];
                $booking->net_profit = $profitRecalc['net_profit'];
                $booking->save();
            }
            StudioHelper::syncPaymentsForBooking($user->id, $booking->id);
        });

        $booking = $booking->fresh();
        StudioHelper::logActivity(
            $user->id,
            'payment_verified',
            "Verifikasi DP: {$booking->client_name}",
            "DP Rp " . number_format($amount, 0, ',', '.') . " untuk {$booking->client_name} diverifikasi oleh {$actor->name}",
            'fa-solid fa-circle-check',
            'green',
            'Booking',
            (string) $booking->id,
            $actor->name
        );

        return response()->json([
            'success' => true,
            'message' => 'Pembayaran DP berhasil diverifikasi.',
            'booking' => $booking,
        ]);
    }

    public function deleteBooking($id)
    {
        $this->ensureSchemaReady();

        try {
            $user = $this->getUser();
            if (!$user) {
                return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
            }

            $booking = Booking::findForOwner($user->id, $id);
            if (!$booking) {
                return response()->json(['success' => false, 'error' => 'Not found'], 404);
            }
            $this->authorize('delete', $booking);

            $bookingId = (string) $booking->id;
            $clientName = $booking->client_name ?: '-';
            Payment::where('user_id', $user->id)->where('booking_id', $booking->id)->delete();
            $booking->delete();

            StudioHelper::markActivitySubjectDeleted($user->id, 'Booking', $bookingId);
            StudioHelper::logActivity(
                $user->id,
                'booking_deleted',
                "Booking Dihapus: {$clientName}",
                "Menghapus booking #{$bookingId} ({$clientName})",
                'fa-regular fa-trash-can',
                'red',
                'Booking',
                $bookingId,
                auth()->user()?->name
            );

            return response()->json(['success' => true]);
        } catch (\Throwable $e) {
            Log::error('deleteBooking error: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Gagal menghapus booking. Silakan coba lagi.'], 500);
        }
    }

    public function getPackages()
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'data' => []], 401);
        }
        $packages = StudioPackage::where('user_id', $user->id)
            ->whereIn(\Illuminate\Support\Facades\DB::raw("LOWER(COALESCE(status, 'aktif'))"), ['aktif', 'active'])
            ->whereRaw("COALESCE(description, '') != ?", ['Otomatis ditarik dari data transaksi booking'])
            ->orderBy('name', 'asc')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'uuid' => $p->uuid,
                'name' => $p->name,
                'price' => (float) $p->price,
                'category' => $p->category,
                'status' => $p->status,
            ]);
        return response()->json(['success' => true, 'data' => $packages]);
    }

    public function savePackage(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $name = strip_tags(trim((string) $request->input('name', '')));
        $price = max(0, (float) $request->input('price', 0));
        if ($name === '') {
            return response()->json(['success' => false, 'error' => 'Nama paket wajib diisi.'], 422);
        }

        $pkg = StudioPackage::where('user_id', $user->id)
            ->whereRaw('LOWER(name) = ?', [strtolower($name)])
            ->first();

        if ($pkg) {
            $oldName = (string) $pkg->name;
            $oldPrice = (float) $pkg->price;
            $pkg->price = $price;
            $pkg->name = $name;
            $pkg->save();
            StudioHelper::logPackageActivity(
                $user->id,
                'updated',
                (string) $pkg->name,
                (float) $pkg->price,
                $oldPrice,
                'StudioPackage',
                (string) $pkg->id,
                $pkg->category,
                (float) ($pkg->hpp_total ?? 0),
                $oldName
            );
        } else {
            $pkg = StudioPackage::create([
                'user_id' => $user->id,
                'name' => $name,
                'category' => 'Studio',
                'price' => $price,
                'status' => 'aktif',
            ]);
            StudioHelper::logPackageActivity(
                $user->id,
                'created',
                (string) $pkg->name,
                (float) $pkg->price,
                null,
                'StudioPackage',
                (string) $pkg->id,
                $pkg->category,
                0.0
            );
        }

        return response()->json(['success' => true, 'data' => $pkg]);
    }

    public function deletePackage($id)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $pkg = StudioPackage::findForOwner($user->id, $id);
        if (!$pkg) {
            return response()->json(['success' => false, 'error' => 'Paket tidak ditemukan.'], 404);
        }
        $this->authorize('delete', $pkg);
        $pkgId = (string) $pkg->id;
        $pkgName = (string) $pkg->name;
        $pkgPrice = (float) $pkg->price;
        $pkg->delete();
        StudioHelper::logPackageActivity(
            $user->id,
            'deleted',
            $pkgName,
            $pkgPrice,
            null,
            'StudioPackage',
            $pkgId
        );
        return response()->json(['success' => true]);
    }

    public function getHppTemplates()
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'data' => []], 401);
        }
        $settings = \App\Models\StudioOperationalSetting::where('user_id', $user->id)->first();
        $templates = ($settings && is_array($settings->hpp_templates)) ? $settings->hpp_templates : [];
        return response()->json(['success' => true, 'data' => $templates]);
    }

    public function saveHppTemplates(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $templates = $request->input('templates', []);
        if (!is_array($templates)) {
            $templates = [];
        }

        $sanitized = [];
        foreach ($templates as $t) {
            $tName = strip_tags(trim((string) ($t['name'] ?? '')));
            if ($tName === '') {
                continue;
            }
            $sanitized[] = [
                'name' => $tName,
                'items' => is_array($t['items'] ?? null) ? array_values($t['items']) : [],
            ];
        }

        $settings = \App\Models\StudioOperationalSetting::firstOrCreate(
            ['user_id' => $user->id],
            [
                'daily_quota_sessions' => 2,
                'open_hour' => '08:00',
                'close_hour' => '21:00',
                'slot_duration_hours' => 4.0,
            ]
        );
        $settings->hpp_templates = $sanitized;
        $settings->save();

        return response()->json(['success' => true, 'data' => $sanitized]);
    }
}
