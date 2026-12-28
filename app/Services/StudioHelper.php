<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Chat;
use App\Models\FinancialExpense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StudioPackage;
use App\Models\SystemActivity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StudioHelper
{
    /**
     * Normalize Indonesian WhatsApp / phone numbers into 62xxxxxxxxxx format.
     */
    public static function normalizePhone(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '-') {
            return '';
        }

        // Strip @s.whatsapp.net or @c.us suffix if present
        $raw = preg_replace('/@.*$/', '', $raw);
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '620')) {
            return '62' . ltrim(substr($digits, 2), '0');
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }
        return $digits;
    }

    /**
     * Validate normalized Indonesian/WhatsApp phone number (accepts 08..., +62..., 62..., 8...).
     */
    public static function isValidPhone(?string $raw): bool
    {
        $normalized = self::normalizePhone($raw);
        if ($normalized === '') {
            return false;
        }
        return preg_match('/^62[0-9]{7,13}$/', $normalized) === 1;
    }

    /**
     * Authoritative contract total for a Booking (prefers synced total_income/grand_total when extra packages exist,
     * otherwise computes from package_price * qty + addons - discount).
     */
    public static function getBookingContractTotal(Booking $booking): float
    {
        $qty = max(1, (int) ($booking->package_qty ?: 1));
        $addonTotal = 0.0;
        if (is_array($booking->addons)) {
            foreach ($booking->addons as $ad) {
                $adQty = max(1, (int) ($ad['qty'] ?? 1));
                $addonTotal += ((float) ($ad['price'] ?? 0)) * $adQty;
            }
        }
        $pkgComputed = max(0.0, (((float) ($booking->package_price ?: 0)) * $qty) + $addonTotal - (float) ($booking->discount ?: 0));
        $storedIncome = (float) ($booking->total_income ?: 0);

        if ($storedIncome > $pkgComputed && $pkgComputed > 0) {
            return $storedIncome;
        }
        return $pkgComputed > 0 ? $pkgComputed : max(0.0, $storedIncome);
    }

    /**
     * Calculate accurate booking financial breakdown including linked expenses and package HPP.
     */
    public static function calculateBookingProfit(Booking $booking, ?float $overrideGross = null): array
    {
        return BookingProfit::calculate($booking, $overrideGross);
    }

    /**
     * Seed an initial Payment row if a legacy booking has paid_amount > 0 but no Payment rows yet.
     */
    public static function ensureLegacyBookingPaymentSeeded(int $ownerId, Booking $booking, ?string $actorName = null): float
    {
        if (!Schema::hasTable('payments')) {
            return (float) ($booking->paid_amount ?? 0);
        }

        $alreadyPaid = (float) Payment::where('user_id', $ownerId)
            ->where('booking_id', $booking->id)
            ->sum('amount');

        if ($alreadyPaid <= 0 && (float) ($booking->paid_amount ?? 0) > 0) {
            Payment::create([
                'user_id' => $ownerId,
                'booking_id' => $booking->id,
                'amount' => (float) $booking->paid_amount,
                'payment_date' => $booking->payment_date ?: now('Asia/Jakarta')->format('Y-m-d'),
                'method' => 'Transfer Bank',
                'note' => 'DP Sebelumnya',
                'recorded_by' => $actorName ?: 'Admin',
            ]);
            return (float) $booking->paid_amount;
        }

        return $alreadyPaid;
    }

    /**
     * Sync booking & linked invoices from single-source Payment rows.
     */
    public static function syncPaymentsForBooking(int $ownerId, int $bookingId, bool $forceFromPayments = false): ?Booking
    {
        $booking = Booking::where('user_id', $ownerId)->find($bookingId);
        if (!$booking) {
            return null;
        }

        if (!Schema::hasTable('payments')) {
            return $booking;
        }

        $payments = Payment::where('user_id', $ownerId)
            ->where('booking_id', $booking->id)
            ->orderBy('payment_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $totalPaid = (float) $payments->sum('amount');
        $gross = self::getBookingContractTotal($booking);
        $paymentCount = $payments->count();

        if ($paymentCount === 0 && !$forceFromPayments && (float) ($booking->paid_amount ?? 0) > 0) {
            // Legacy booking without Payment rows yet: preserve paid_amount and keep linked invoices synced
            $invPaid = (float) $booking->paid_amount;
            $bookingStatus = ($gross > 0 && $invPaid >= $gross) ? 'Lunas' : 'DP 1';
            if ($booking->payment_status !== $bookingStatus) {
                $booking->payment_status = $bookingStatus;
                $booking->save();
            }

            if (Schema::hasTable('invoices')) {
                foreach (Invoice::where('user_id', $ownerId)->where('booking_id', $booking->id)->get() as $inv) {
                    $invGrand = (float) $inv->grand_total;
                    $invRem = max(0, $invGrand - $invPaid);
                    $inv->dp1_amount = $invPaid;
                    $inv->dp2_amount = 0.0;
                    $inv->total_dp = $invPaid;
                    $inv->remaining_balance = $invRem;
                    $inv->payment_status = ($invPaid > 0 && $invRem <= 0 && $invGrand > 0) ? 'Lunas' : 'Terbayar Sebagian';
                    $inv->save();
                }
            }
            return $booking;
        }

        if ($totalPaid <= 0) {
            $bookingStatus = 'Menunggu DP';
        } elseif ($gross > 0 && $totalPaid >= $gross) {
            $bookingStatus = 'Lunas';
        } elseif ($paymentCount >= 2) {
            $bookingStatus = 'Termin ' . $paymentCount;
        } else {
            $bookingStatus = 'DP 1';
        }

        $latestPayment = $payments->last();

        $oldStatus = (string) ($booking->payment_status ?? '');
        $booking->paid_amount = $totalPaid;
        $booking->payment_status = $bookingStatus;
        if ($latestPayment && $latestPayment->payment_date) {
            $booking->payment_date = $latestPayment->payment_date->format('Y-m-d');
        }
        $booking->save();

        if ($oldStatus !== '' && $oldStatus !== $bookingStatus) {
            self::logActivity(
                $ownerId,
                'booking_payment_status_changed',
                "Status Bayar Booking: {$booking->client_name}",
                "Status pembayaran {$booking->client_name} berubah dari {$oldStatus} menjadi {$bookingStatus}",
                'fa-solid fa-money-check-dollar',
                'blue',
                'Booking',
                (string) $booking->id
            );
        }

        // Sync all invoices connected to this booking
        if (Schema::hasTable('invoices')) {
            $invoices = Invoice::where('user_id', $ownerId)->where('booking_id', $booking->id)->get();
            $mappedPayments = $payments->map(function ($p) {
                return [
                    'id' => (string) $p->id,
                    'amount' => (float) $p->amount,
                    'date' => $p->payment_date ? $p->payment_date->format('Y-m-d') : date('Y-m-d'),
                    'note' => $p->note ?: 'Pembayaran',
                    'method' => $p->method ?: 'Transfer Bank',
                    'recorded_by' => $p->recorded_by ?: 'Admin',
                ];
            })->values()->all();

            $dp1 = $payments->isNotEmpty() ? (float) $payments->first()->amount : 0.0;
            $dp2 = max(0.0, $totalPaid - $dp1);

            foreach ($invoices as $inv) {
                $invGrand = (float) $inv->grand_total;
                $invPaid = $totalPaid;
                $invRem = max(0, $invGrand - $invPaid);
                $invStatus = 'Belum Dibayar';
                if ($invPaid > 0 && $invRem <= 0 && $invGrand > 0) {
                    $invStatus = 'Lunas';
                } elseif ($invPaid > 0) {
                    $invStatus = 'Terbayar Sebagian';
                }

                $inv->payments = $mappedPayments;
                $inv->dp1_amount = $dp1;
                $inv->dp2_amount = $dp2;
                $inv->total_dp = $invPaid;
                $inv->remaining_balance = $invRem;
                $inv->payment_status = $invStatus;
                $inv->save();
            }
        }

        return $booking;
    }

    protected static function isGenericClientName(?string $name): bool
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '' || $trimmed === '-' || strtolower($trimmed) === 'klien baru') {
            return true;
        }
        return preg_match('/^[+0-9\s\-]{6,}$/', $trimmed) === 1;
    }

    protected static function leadNamesMatch(?string $a, ?string $b): bool
    {
        if (self::isGenericClientName($a) || self::isGenericClientName($b)) {
            return true;
        }
        $na = strtolower(preg_replace('/\s+/', ' ', trim((string) $a)));
        $nb = strtolower(preg_replace('/\s+/', ' ', trim((string) $b)));
        return $na === $nb;
    }

    /**
     * Find an existing Lead matching phone + client identity, without merging distinct Booked clients sharing a test phone.
     */
    public static function findMatchingLeadForClient(int $ownerId, string $normalizedPhone, ?string $clientName = null): ?Chat
    {
        if ($normalizedPhone === '' || !Schema::hasTable('chats')) {
            return null;
        }

        $local08 = str_starts_with($normalizedPhone, '62') ? '0' . substr($normalizedPhone, 2) : $normalizedPhone;
        $plus62 = '+' . $normalizedPhone;

        $candidates = Chat::where('user_id', $ownerId)
            ->where(function ($q) use ($normalizedPhone, $local08, $plus62) {
                $q->where('client_wa_number', $normalizedPhone)
                  ->orWhere('client_wa_number', $local08)
                  ->orWhere('client_wa_number', $plus62);
            })
            ->orderBy('id', 'asc')
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $targetLower = strtolower(preg_replace('/\s+/', ' ', trim((string) $clientName)));

        // 1. Exact client name match (case-insensitive)
        if ($targetLower !== '' && !self::isGenericClientName($clientName)) {
            foreach ($candidates as $cand) {
                $candLower = strtolower(preg_replace('/\s+/', ' ', trim((string) $cand->client_name)));
                if ($candLower === $targetLower) {
                    return $cand;
                }
            }
        }

        // 2. Generic / phone-only incoming WA lead
        foreach ($candidates as $cand) {
            if (self::isGenericClientName($cand->client_name)) {
                return $cand;
            }
        }

        // 3. Unbooked lead sharing a meaningful name word (not generic test prefix 'tes'/'test')
        if ($targetLower !== '' && !self::isGenericClientName($clientName)) {
            $stopWords = ['tes', 'test', 'kak', 'mas', 'mbak', 'bpk', 'ibu', 'dan'];
            $targetWords = array_diff(preg_split('/[\s&,\-]+/', $targetLower, -1, PREG_SPLIT_NO_EMPTY), $stopWords);
            foreach ($candidates as $cand) {
                if (in_array($cand->status, ['Booked', 'Lost'], true)) {
                    continue;
                }
                if (Schema::hasTable('bookings') && Booking::where('user_id', $ownerId)->where('lead_id', $cand->id)->exists()) {
                    continue;
                }
                $candLower = strtolower(preg_replace('/\s+/', ' ', trim((string) $cand->client_name)));
                $candWords = array_diff(preg_split('/[\s&,\-]+/', $candLower, -1, PREG_SPLIT_NO_EMPTY), $stopWords);
                $overlap = array_filter(array_intersect($targetWords, $candWords), fn ($w) => mb_strlen($w) >= 3);
                if (!empty($overlap)) {
                    return $cand;
                }
            }
        }

        return null;
    }

    /**
     * Find or create a Lead (Chat) for a booking and mark its status as Booked.
     */
    public static function syncLeadForBooking(int $ownerId, Booking $booking, bool $syncIdentity = false): ?Chat
    {
        if (!Schema::hasTable('chats')) {
            return null;
        }

        $normalizedPhone = self::normalizePhone($booking->client_wa_number);
        $chat = null;

        if (!empty($booking->lead_id)) {
            $chat = Chat::where('user_id', $ownerId)->find($booking->lead_id);
        }
        if (!$chat && !empty($booking->chat_id)) {
            $chat = Chat::where('user_id', $ownerId)->find($booking->chat_id);
        }
        if (!$chat && $normalizedPhone !== '') {
            $chat = self::findMatchingLeadForClient($ownerId, $normalizedPhone, $booking->client_name);
        }

        $hasName = !empty($booking->client_name) && trim((string) $booking->client_name) !== '' && $booking->client_name !== 'Klien Baru';

        if (!$chat && ($normalizedPhone !== '' || $hasName)) {
            $chat = Chat::create([
                'user_id' => $ownerId,
                'client_name' => $booking->client_name ?: 'Klien Baru',
                'client_wa_number' => $normalizedPhone,
                'status' => 'Booked',
                'lead_score' => 'Hot',
                'package' => $booking->package_name,
                'event_date' => $booking->event_date ? $booking->event_date->format('Y-m-d') : null,
                'location' => $booking->event_address ?: $booking->client_address,
            ]);
        } elseif ($chat) {
            $chat->status = 'Booked';
            if (($syncIdentity || self::isGenericClientName($chat->client_name)) && !empty($booking->client_name)) {
                $chat->client_name = $booking->client_name;
            }
            if (($syncIdentity || empty($chat->client_wa_number)) && $normalizedPhone !== '') {
                $chat->client_wa_number = $normalizedPhone;
            } elseif ($normalizedPhone !== '' && self::normalizePhone($chat->client_wa_number) === $normalizedPhone && $chat->client_wa_number !== $normalizedPhone) {
                $chat->client_wa_number = $normalizedPhone;
            }
            if (($syncIdentity || empty($chat->package)) && !empty($booking->package_name)) {
                $chat->package = $booking->package_name;
            }
            if (($syncIdentity || empty($chat->event_date)) && !empty($booking->event_date)) {
                $chat->event_date = $booking->event_date->format('Y-m-d');
            }
            if ($syncIdentity && (!empty($booking->event_address) || !empty($booking->client_address))) {
                $chat->location = $booking->event_address ?: $booking->client_address;
            }
            $chat->save();
        }

        if ($chat && Schema::hasColumn('bookings', 'lead_id')) {
            if ($booking->lead_id !== $chat->id || $booking->chat_id !== $chat->id) {
                $booking->lead_id = $chat->id;
                $booking->chat_id = $chat->id;
                $booking->saveQuietly();
            }
        }

        return $chat;
    }

    /**
     * Self-heal any bookings without a linked Lead, whose Lead status is not yet Booked,
     * or whose lead_id was previously merged onto a different client's Lead sharing a test phone.
     */
    public static function syncUnlinkedBookingsToLeads(int $ownerId): void
    {
        if (!Schema::hasTable('bookings') || !Schema::hasTable('chats')) {
            return;
        }

        $bookings = Booking::where('user_id', $ownerId)->orderBy('id', 'asc')->get();
        $chatsById = Chat::where('user_id', $ownerId)->get()->keyBy('id');
        $claimedLeadIds = [];

        foreach ($bookings as $booking) {
            $linkedChat = !empty($booking->lead_id) ? $chatsById->get($booking->lead_id) : null;

            if (!$linkedChat) {
                $booking->lead_id = null;
                $created = self::syncLeadForBooking($ownerId, $booking, false);
                if ($created) {
                    $chatsById->put($created->id, $created);
                    $claimedLeadIds[$created->id] = $booking->client_name;
                }
                continue;
            }

            // If another booking with a DIFFERENT client name already owns this lead_id, give this booking its own Lead
            if (isset($claimedLeadIds[$linkedChat->id]) && !self::leadNamesMatch($claimedLeadIds[$linkedChat->id], $booking->client_name)) {
                $booking->lead_id = null;
                $booking->chat_id = null;
                $created = self::syncLeadForBooking($ownerId, $booking, false);
                if ($created) {
                    $chatsById->put($created->id, $created);
                    $claimedLeadIds[$created->id] = $booking->client_name;
                }
                continue;
            }

            $claimedLeadIds[$linkedChat->id] = $linkedChat->client_name;

            if (!in_array($linkedChat->status, ['Booked', 'Lost'], true)) {
                self::syncLeadForBooking($ownerId, $booking, false);
            }
        }
    }

    /**
     * Synchronize shared non-payment client/event/pricing details across linked Booking, sibling Invoices, and Lead.
     * Never lowers paid_amount or overwrites Payment records.
     */
    public static function syncClientIdentityFromInvoice(int $ownerId, Invoice $invoice): void
    {
        if (empty($invoice->booking_id)) {
            return;
        }

        $booking = Booking::where('user_id', $ownerId)->find($invoice->booking_id);
        if (!$booking) {
            return;
        }

        if (!empty($invoice->client_name)) {
            $booking->client_name = $invoice->client_name;
        }
        if (!empty($invoice->client_wa)) {
            $norm = self::normalizePhone($invoice->client_wa);
            if ($norm !== '') {
                $booking->client_wa_number = $norm;
            }
        }
        if ($invoice->client_address !== null) {
            $booking->client_address = $invoice->client_address;
        }
        if (!empty($invoice->event_date)) {
            $invDateStr = $invoice->event_date instanceof \DateTimeInterface
                ? $invoice->event_date->format('Y-m-d')
                : substr((string) $invoice->event_date, 0, 10);
            if ($invDateStr !== '') {
                $booking->event_date = $invDateStr;
            }
        }

        // Sync contract pricing, package, discount, addons, and total_income from Invoice
        if (!empty($invoice->package_name)) {
            $booking->package_name = $invoice->package_name;
        }
        $booking->package_price = (float) ($invoice->package_price ?? 0);
        $booking->package_qty = max(1, (int) ($invoice->package_qty ?? 1));
        $booking->discount = (float) ($invoice->total_discount ?? ($invoice->discount ?? 0));
        if (is_array($invoice->addons)) {
            $booking->addons = $invoice->addons;
        }
        $invGrand = (float) ($invoice->grand_total ?? 0);
        $booking->total_income = $invGrand;

        $profitCalc = self::calculateBookingProfit($booking, $invGrand);
        $booking->total_operational_cost = $profitCalc['ops_cost'];
        $booking->net_profit = $profitCalc['net_profit'];
        $booking->save();

        // Recalculate payment_status from Payment table (or preserve legacy paid_amount vs new contract total)
        if (Schema::hasTable('payments') && Payment::where('user_id', $ownerId)->where('booking_id', $booking->id)->exists()) {
            self::syncPaymentsForBooking($ownerId, $booking->id);
        } else {
            $paid = (float) ($booking->paid_amount ?? 0);
            if ($paid <= 0) {
                $booking->payment_status = 'Menunggu DP';
            } elseif ($invGrand > 0 && $paid >= $invGrand) {
                $booking->payment_status = 'Lunas';
            } else {
                $booking->payment_status = 'DP 1';
            }
            $booking->save();
        }

        // Propagate to sibling invoices linked to the same booking (without touching payments)
        if (Schema::hasTable('invoices')) {
            Invoice::where('user_id', $ownerId)
                ->where('booking_id', $booking->id)
                ->where('id', '!=', $invoice->id)
                ->update([
                    'client_name' => $booking->client_name,
                    'client_wa' => $booking->client_wa_number,
                    'client_address' => $booking->client_address,
                    'event_date' => $booking->event_date ? $booking->event_date->format('Y-m-d') : null,
                ]);
        }

        self::syncLeadForBooking($ownerId, $booking, true);
    }

    /**
     * Propagate updated Booking identity & pricing to connected Invoices without lowering Payment records.
     */
    public static function syncLinkedInvoicesFromBooking(int $ownerId, Booking $booking): void
    {
        if (!Schema::hasTable('invoices')) {
            return;
        }

        $grand = self::getBookingContractTotal($booking);
        $qty = max(1, (int) ($booking->package_qty ?: 1));
        $pkgSub = (float) ($booking->package_price ?: 0) * $qty;
        $disc = (float) ($booking->discount ?: 0);
        $addonTotal = 0.0;
        if (is_array($booking->addons)) {
            foreach ($booking->addons as $ad) {
                $addonTotal += ((float) ($ad['price'] ?? 0)) * max(1, (int) ($ad['qty'] ?? 1));
            }
        }

        $invoices = Invoice::where('user_id', $ownerId)->where('booking_id', $booking->id)->get();
        foreach ($invoices as $inv) {
            $inv->client_name = $booking->client_name;
            $inv->client_wa = $booking->client_wa_number;
            $inv->client_address = $booking->client_address;
            $inv->event_date = $booking->event_date ? $booking->event_date->format('Y-m-d') : null;
            if (!empty($booking->package_name)) {
                $inv->package_name = $booking->package_name;
            }
            if (empty($inv->extra_packages)) {
                $inv->package_price = (float) ($booking->package_price ?: 0);
                $inv->package_qty = $qty;
                $inv->discount = $disc;
                $inv->subtotal_package = $pkgSub;
                $inv->total_discount = $disc;
                if (is_array($booking->addons)) {
                    $inv->addons = $booking->addons;
                    $inv->total_addon = $addonTotal;
                }
                $inv->grand_total = $grand;
                $paid = (float) ($booking->paid_amount ?? $inv->total_dp ?? 0);
                $rem = max(0.0, $grand - $paid);
                $inv->remaining_balance = $rem;
                $inv->payment_status = ($paid > 0 && $rem <= 0 && $grand > 0) ? 'Lunas' : ($paid > 0 ? 'Terbayar Sebagian' : 'Belum Dibayar');
            }
            $inv->save();
        }

        self::syncPaymentsForBooking($ownerId, $booking->id);
    }

    public static function resolveActorRoleLabel($user = null, ?string $actorOverride = null): string
    {
        if ($actorOverride) {
            $lower = strtolower(trim($actorOverride));
            if (str_starts_with($lower, 'klien')) {
                return 'Klien';
            }
            if ($lower === 'sistem' || $lower === 'ai') {
                return 'Sistem';
            }
        }
        if ($user && method_exists($user, 'getNormalizedRole')) {
            return match ($user->getNormalizedRole()) {
                'owner' => 'Owner',
                'finance' => 'Finance & Accounting',
                'admin_cs' => 'Admin CS',
                'production' => 'Divisi Produksi',
                'karyawan' => 'Karyawan',
                default => ucfirst((string) $user->getNormalizedRole()),
            };
        }
        return $actorOverride ? 'Pengguna' : 'Sistem';
    }

    /**
     * Unified system activity logger using real authenticated user name & role.
     */
    public static function logActivity(int $ownerId, string $type, string $title, string $desc = '', string $icon = 'fa-solid fa-bell', string $color = 'purple', ?string $subjectType = null, ?string $subjectId = null, ?string $actorOverride = null): void
    {
        try {
            if (!class_exists(SystemActivity::class) || !Schema::hasTable('system_activities')) {
                return;
            }

            $user = Auth::user();
            $actor = $actorOverride ?: ($user ? ($user->name ?: $user->email) : 'Sistem');

            $data = [
                'user_id' => $ownerId,
                'type' => $type,
                'actor' => $actor,
                'title' => $title,
                'desc' => $desc ?: $title,
                'icon' => $icon,
                'color' => $color,
            ];

            if (Schema::hasColumn('system_activities', 'actor_role')) {
                $data['actor_role'] = self::resolveActorRoleLabel($user, $actorOverride);
            }
            if (Schema::hasColumn('system_activities', 'subject_type')) {
                $data['subject_type'] = $subjectType;
                $data['subject_id'] = $subjectId;
            }

            SystemActivity::create($data);
        } catch (\Throwable $e) {
            // Do not break business flow if activity logging fails
        }
    }

    /**
     * RT-27: Unified helper to log Master Paket creation, price/detail updates, and deletion.
     */
    public static function logPackageActivity(
        int $ownerId,
        string $action,
        string $packageName,
        float $newPrice,
        ?float $oldPrice = null,
        string $subjectType = 'StudioPackage',
        string $subjectId = '',
        ?string $category = null,
        ?float $hppTotal = null,
        ?string $oldName = null
    ): void {
        $newPriceFmt = 'Rp ' . number_format($newPrice, 0, ',', '.');
        $actorName = Auth::user()?->name;

        if ($action === 'created') {
            $parts = ["Menambahkan paket {$packageName}" . ($category ? " ({$category})" : '') . " dengan harga {$newPriceFmt}"];
            if ($hppTotal !== null) {
                $parts[] = 'HPP Rp ' . number_format($hppTotal, 0, ',', '.');
            }
            self::logActivity(
                $ownerId,
                'package_created',
                "Paket Baru: {$packageName}",
                implode(' · ', $parts),
                'fa-solid fa-box-open',
                'purple',
                $subjectType,
                $subjectId,
                $actorName
            );
            return;
        }

        if ($action === 'updated') {
            $changes = [];
            if ($oldName !== null && $oldName !== $packageName) {
                $changes[] = "nama diubah dari {$oldName} menjadi {$packageName}";
            }
            if ($oldPrice !== null && abs($oldPrice - $newPrice) >= 0.01) {
                $oldPriceFmt = 'Rp ' . number_format($oldPrice, 0, ',', '.');
                $changes[] = "harga diubah dari {$oldPriceFmt} menjadi {$newPriceFmt}";
            } else {
                $changes[] = "harga {$newPriceFmt}";
            }
            if ($hppTotal !== null) {
                $changes[] = 'HPP Rp ' . number_format($hppTotal, 0, ',', '.');
            }

            self::logActivity(
                $ownerId,
                'package_updated',
                "Paket Diperbarui: {$packageName}",
                "Memperbarui paket {$packageName}: " . implode(', ', $changes),
                'fa-solid fa-pen-to-square',
                'orange',
                $subjectType,
                $subjectId,
                $actorName
            );
            return;
        }

        if ($action === 'deleted') {
            if ($subjectId !== '') {
                self::markActivitySubjectDeleted($ownerId, $subjectType, $subjectId);
            }
            self::logActivity(
                $ownerId,
                'package_deleted',
                "Paket Dihapus: {$packageName}",
                "Menghapus paket {$packageName} (harga {$newPriceFmt})",
                'fa-regular fa-trash-can',
                'red',
                $subjectType,
                $subjectId,
                $actorName
            );
        }
    }

    /**
     * Mark previous activities referencing a deleted subject as deleted.
     */
    public static function markActivitySubjectDeleted(int $ownerId, string $subjectType, string $subjectId): void
    {
        try {
            if (Schema::hasTable('system_activities') && Schema::hasColumn('system_activities', 'is_deleted_subject')) {
                SystemActivity::where('user_id', $ownerId)
                    ->where('subject_type', $subjectType)
                    ->where('subject_id', $subjectId)
                    ->update(['is_deleted_subject' => true]);
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * BUG-35: Dynamically flag any activity referencing a subject that no longer exists in DB.
     */
    public static function enrichDeletedSubjects(int $ownerId, $activities): void
    {
        try {
            $modelMap = [
                'Booking' => \App\Models\Booking::class,
                'Invoice' => \App\Models\Invoice::class,
                'Quotation' => \App\Models\Quotation::class,
                'FinancialExpense' => \App\Models\FinancialExpense::class,
                'Chat' => \App\Models\Chat::class,
                'StudioPackage' => \App\Models\StudioPackage::class,
                'StudioAddon' => \App\Models\StudioAddon::class,
                'InvoicePackage' => \App\Models\InvoicePackage::class,
            ];

            $idsByType = [];
            foreach ($activities as $act) {
                if (str_ends_with((string) ($act->type ?? ''), '_deleted')) {
                    continue;
                }
                $type = (string) ($act->subject_type ?? '');
                $sid = (string) ($act->subject_id ?? '');
                if ($type !== '' && $sid !== '' && isset($modelMap[$type]) && !($act->is_deleted_subject ?? false)) {
                    $idsByType[$type][] = $sid;
                }
            }

            $existingByType = [];
            foreach ($idsByType as $type => $ids) {
                $modelClass = $modelMap[$type];
                $existingByType[$type] = $modelClass::where('user_id', $ownerId)
                    ->whereIn('id', array_unique($ids))
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->flip()
                    ->all();
            }

            foreach ($activities as $act) {
                $type = (string) ($act->subject_type ?? '');
                $sid = (string) ($act->subject_id ?? '');
                if ($type !== '' && $sid !== '' && isset($existingByType[$type])) {
                    if (!isset($existingByType[$type][$sid])) {
                        $act->is_deleted_subject = true;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * BUG-37: Verify Cloudflare Turnstile token when secret key is configured.
     * Returns null when verification passes (or Turnstile is not configured), or a 422 JsonResponse on failure.
     */
    public static function verifyTurnstile(\Illuminate\Http\Request $request): ?\Illuminate\Http\JsonResponse
    {
        $turnstileSecret = config('services.turnstile.secret') ?: env('TURNSTILE_SECRET_KEY');
        if (empty($turnstileSecret)) {
            return null;
        }

        $cfToken = (string) $request->input('cf-turnstile-response', '');
        if ($cfToken === '') {
            return response()->json([
                'success' => false,
                'message' => 'Harap selesaikan verifikasi keamanan (Captcha) terlebih dahulu.',
            ], 422);
        }

        try {
            $verify = \Illuminate\Support\Facades\Http::asForm()
                ->timeout(8)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => $turnstileSecret,
                    'response' => $cfToken,
                    'remoteip' => self::getRealClientIp($request),
                ]);
            if (!$verify->successful() || !($verify->json('success') === true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Verifikasi keamanan (Captcha) gagal. Silakan coba lagi.',
                ], 422);
            }
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memverifikasi keamanan. Silakan coba lagi.',
            ], 422);
        }

        return null;
    }

    /**
     * RT-22: Resolve real public client IP behind Render/Cloudflare trusted proxies.
     */
    public static function getRealClientIp(\Illuminate\Http\Request $request): string
    {
        if ($request->isFromTrustedProxy()) {
            foreach (['CF-Connecting-IP', 'True-Client-IP'] as $header) {
                $val = trim((string) $request->headers->get($header, ''));
                if ($val !== '' && filter_var($val, FILTER_VALIDATE_IP)) {
                    return $val;
                }
            }

            $xff = trim((string) $request->headers->get('X-Forwarded-For', ''));
            if ($xff !== '') {
                foreach (array_map('trim', explode(',', $xff)) as $candidate) {
                    if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                        return $candidate;
                    }
                }
            }
        }

        return (string) ($request->ip() ?: $request->server('REMOTE_ADDR') ?: 'unknown');
    }

    /**
     * AMB-03: Build authoritative default T&C text directly from Settings business rules.
     */
    public static function buildDefaultTermsText($owner): string
    {
        $dpPct = (int) ($owner->dp_percentage ?? 20);
        $pelDays = (int) ($owner->pelunasan_days ?? 7);
        $resMax = (int) ($owner->reschedule_max ?? 1);
        $resDays = (int) ($owner->reschedule_days ?? 60);
        $transport = trim((string) ($owner->transport_rule ?? ''))
            ?: 'Biaya transport & akomodasi tim di luar area studio ditanggung klien sesuai kesepakatan.';

        return "1. Booking tanggal dianggap sah setelah DP {$dpPct}% diterima.\n"
            . "2. Pelunasan dilakukan maksimal H-{$pelDays} sebelum acara.\n"
            . "3. DP tidak dapat dikembalikan, namun dapat dipindah {$resMax}x reschedule (maks. H-{$resDays}).\n"
            . "4. {$transport}\n"
            . "5. File mentah (RAW) tidak diberikan kecuali ada kesepakatan tertulis.";
    }

    /**
     * AMB-03: Synchronize Knowledge Base T&C and default rule FAQs whenever Settings business rules change.
     */
    public static function syncBusinessRulesToKnowledge($owner): void
    {
        if (!$owner) {
            return;
        }
        $dpPct = (int) ($owner->dp_percentage ?? 20);
        $pelDays = (int) ($owner->pelunasan_days ?? 7);
        $resMax = (int) ($owner->reschedule_max ?? 1);
        $resDays = (int) ($owner->reschedule_days ?? 60);
        $transport = trim((string) ($owner->transport_rule ?? ''))
            ?: 'Biaya transport & akomodasi tim di luar area studio ditanggung klien sesuai kesepakatan.';

        try {
            $owner->default_terms = self::buildDefaultTermsText($owner);
            $owner->save();
        } catch (\Throwable $e) {
        }

        try {
            if (class_exists(\App\Models\Faq::class) && Schema::hasTable('faqs')) {
                $dpFaq = \App\Models\Faq::where('user_id', $owner->id)
                    ->where('question', 'Berapa DP untuk booking tanggal?')
                    ->first();
                if ($dpFaq) {
                    $dpFaq->answer = "DP sebesar {$dpPct}% dari total paket untuk mengunci tanggal acara.";
                    $dpFaq->save();
                }

                $resFaq = \App\Models\Faq::where('user_id', $owner->id)
                    ->where('question', 'Apakah bisa reschedule?')
                    ->first();
                if ($resFaq) {
                    $resFaq->answer = "Bisa {$resMax}x reschedule maksimal H-{$resDays} sebelum acara tanpa biaya tambahan.";
                    $resFaq->save();
                }

                $transFaq = \App\Models\Faq::where('user_id', $owner->id)
                    ->where('question', 'Apakah melayani luar kota?')
                    ->first();
                if ($transFaq) {
                    $transFaq->answer = $transport;
                    $transFaq->save();
                }

                $pelFaq = \App\Models\Faq::where('user_id', $owner->id)
                    ->where('question', 'Kapan batas pelunasan pembayaran?')
                    ->first();
                if ($pelFaq) {
                    $pelFaq->answer = "Pelunasan dilakukan maksimal H-{$pelDays} sebelum acara.";
                    $pelFaq->save();
                }
            }
        } catch (\Throwable $e) {
        }
    }
}
