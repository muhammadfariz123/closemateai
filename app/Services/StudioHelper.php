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
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }
        return $digits;
    }

    /**
     * Calculate accurate booking financial breakdown including linked expenses and package HPP.
     */
    public static function calculateBookingProfit(Booking $booking, bool $recomputeGross = false): array
    {
        $qty = max(1, (int) ($booking->package_qty ?: 1));
        $addonsTotal = 0.0;
        if (is_array($booking->addons)) {
            foreach ($booking->addons as $ad) {
                $adQty = max(1, (int) ($ad['qty'] ?? 1));
                $adPrice = (float) ($ad['price'] ?? 0);
                $addonsTotal += ($adPrice * $adQty);
            }
        }
        $pkgTotal = max(0, (((float) ($booking->package_price ?: 0)) * $qty) + $addonsTotal - (float) ($booking->discount ?: 0));
        $baseIncome = (float) ($booking->total_income ?: 0);
        $gross = max(0, ($recomputeGross || $baseIncome <= 0) ? $pkgTotal : $baseIncome);

        $opsBreakdownCost = (float) ($booking->total_operational_cost ?: 0);

        $linkedExpenses = 0.0;
        if (Schema::hasTable('financial_expenses')) {
            $linkedExpenses = (float) FinancialExpense::where('user_id', $booking->user_id)
                ->where('booking_id', $booking->id)
                ->sum('amount');
        }

        $packageHpp = 0.0;
        if ($opsBreakdownCost <= 0 && !empty($booking->package_name) && Schema::hasTable('studio_packages')) {
            $pkg = StudioPackage::where('user_id', $booking->user_id)
                ->whereRaw('LOWER(name) = ?', [strtolower(trim($booking->package_name))])
                ->first();
            if ($pkg && $pkg->hpp_total > 0) {
                $packageHpp = (float) $pkg->hpp_total * $qty;
            }
        }

        $totalCost = $opsBreakdownCost + $linkedExpenses + $packageHpp;
        $netProfit = $gross - $totalCost;

        return [
            'gross' => $gross,
            'ops_cost' => $opsBreakdownCost,
            'linked_expenses' => $linkedExpenses,
            'package_hpp' => $packageHpp,
            'total_cost' => $totalCost,
            'net_profit' => $netProfit,
        ];
    }

    /**
     * Sync booking & linked invoices from single-source Payment rows.
     */
    public static function syncPaymentsForBooking(int $ownerId, int $bookingId): ?Booking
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
        $gross = (float) ($booking->total_income ?: ((float) $booking->package_price * max(1, (int) ($booking->package_qty ?: 1)) - (float) ($booking->discount ?: 0)));
        $paymentCount = $payments->count();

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

        $booking->paid_amount = $totalPaid;
        $booking->payment_status = $bookingStatus;
        if ($latestPayment && $latestPayment->payment_date) {
            $booking->payment_date = $latestPayment->payment_date->format('Y-m-d');
        }
        $booking->save();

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
            $chat = Chat::where('user_id', $ownerId)
                ->where(function ($q) use ($normalizedPhone, $booking) {
                    $q->where('client_wa_number', $normalizedPhone)
                      ->orWhere('client_wa_number', $booking->client_wa_number);
                })
                ->first();
        }

        if (!$chat && $normalizedPhone !== '') {
            $chat = Chat::create([
                'user_id' => $ownerId,
                'client_name' => $booking->client_name ?: 'Klien Baru',
                'client_wa_number' => $normalizedPhone,
                'status' => 'Booking',
                'lead_score' => 'Hot',
                'package' => $booking->package_name,
                'event_date' => $booking->event_date ? $booking->event_date->format('Y-m-d') : null,
                'location' => $booking->event_address ?: $booking->client_address,
            ]);
        } elseif ($chat) {
            $chat->status = 'Booking';
            if ($syncIdentity && !empty($booking->client_name)) {
                $chat->client_name = $booking->client_name;
            }
            if ($syncIdentity && $normalizedPhone !== '') {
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
     * Synchronize shared client identity, package pricing, and payment status across linked Booking, Invoices, Lead, and Finance.
     * Never deletes or lowers Payment records or paid_amount.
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

        // Sync contract/package values so Booking & Finance stay 100% in sync with edited Invoice
        if (!empty($invoice->package_name)) {
            $booking->package_name = $invoice->package_name;
        }
        $booking->package_price = (float) ($invoice->package_price ?? 0);
        $booking->package_qty = max(1, (int) ($invoice->package_qty ?: 1));
        $booking->discount = (float) ($invoice->total_discount ?? $invoice->discount ?? 0);
        if (is_array($invoice->addons)) {
            $booking->addons = $invoice->addons;
        }
        $booking->total_income = (float) ($invoice->grand_total ?? 0);

        $profitCalc = self::calculateBookingProfit($booking, false);
        $booking->total_operational_cost = $profitCalc['total_cost'];
        $booking->net_profit = $profitCalc['net_profit'];
        $booking->save();

        // Propagate contract & client values to sibling invoices linked to the same booking (without touching payments)
        if (Schema::hasTable('invoices')) {
            Invoice::where('user_id', $ownerId)
                ->where('booking_id', $booking->id)
                ->where('id', '!=', $invoice->id)
                ->update([
                    'client_name' => $booking->client_name,
                    'client_wa' => $booking->client_wa_number,
                    'client_address' => $booking->client_address,
                    'event_date' => $booking->event_date ? $booking->event_date->format('Y-m-d') : null,
                    'package_name' => $booking->package_name,
                    'package_price' => $booking->package_price,
                    'package_qty' => $booking->package_qty,
                    'discount' => (float) ($invoice->discount ?? 0),
                    'total_discount' => $booking->discount,
                    'subtotal_package' => (float) ($invoice->subtotal_package ?? ($booking->package_price * $booking->package_qty)),
                    'total_addon' => (float) ($invoice->total_addon ?? 0),
                    'grand_total' => $booking->total_income,
                ]);
        }

        // Re-evaluate payment_status & remaining_balance against updated grand_total
        $hasPaymentRows = Schema::hasTable('payments')
            && Payment::where('user_id', $ownerId)->where('booking_id', $booking->id)->exists();
        if ($hasPaymentRows) {
            self::syncPaymentsForBooking($ownerId, $booking->id);
        } else {
            $paid = (float) ($booking->paid_amount ?? 0);
            $gross = (float) $booking->total_income;
            if ($paid <= 0) {
                $booking->payment_status = 'Menunggu DP';
            } elseif ($gross > 0 && $paid >= $gross) {
                $booking->payment_status = 'Lunas';
            } else {
                $booking->payment_status = 'DP 1';
            }
            $booking->save();
        }

        self::syncLeadForBooking($ownerId, $booking, true);
    }

    /**
     * Propagate updated Booking client/event/pricing details to connected Invoices without lowering payments.
     */
    public static function syncLinkedInvoicesFromBooking(int $ownerId, Booking $booking): void
    {
        if (!Schema::hasTable('invoices')) {
            return;
        }

        $gross = (float) ($booking->total_income ?: ((float) $booking->package_price * max(1, (int) ($booking->package_qty ?: 1)) - (float) ($booking->discount ?: 0)));
        $qty = max(1, (int) ($booking->package_qty ?: 1));
        $subPkg = (float) ($booking->package_price ?: 0) * $qty;
        $addonTotal = 0.0;
        if (is_array($booking->addons)) {
            foreach ($booking->addons as $ad) {
                $addonTotal += ((float) ($ad['price'] ?? 0)) * max(1, (int) ($ad['qty'] ?? 1));
            }
        }

        Invoice::where('user_id', $ownerId)
            ->where('booking_id', $booking->id)
            ->update([
                'client_name' => $booking->client_name,
                'client_wa' => $booking->client_wa_number,
                'client_address' => $booking->client_address,
                'event_date' => $booking->event_date ? $booking->event_date->format('Y-m-d') : null,
                'package_name' => $booking->package_name,
                'package_price' => (float) ($booking->package_price ?: 0),
                'package_qty' => $qty,
                'discount' => (float) ($booking->discount ?: 0),
                'total_discount' => (float) ($booking->discount ?: 0),
                'subtotal_package' => $subPkg,
                'total_addon' => $addonTotal,
                'grand_total' => $gross,
            ]);

        if (Schema::hasTable('payments') && Payment::where('user_id', $ownerId)->where('booking_id', $booking->id)->exists()) {
            self::syncPaymentsForBooking($ownerId, $booking->id);
        }
    }

    /**
     * Unified system activity logger using real authenticated user name.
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
}
