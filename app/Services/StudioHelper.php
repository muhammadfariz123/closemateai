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
    public static function calculateBookingProfit(Booking $booking): array
    {
        $qty = max(1, (int) ($booking->package_qty ?: 1));
        $baseIncome = (float) ($booking->total_income ?: 0);
        $pkgTotal = ((float) ($booking->package_price ?: 0)) * $qty - (float) ($booking->discount ?: 0);
        $gross = max(0, $baseIncome > 0 ? $baseIncome : $pkgTotal);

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
     * Synchronize shared non-payment client/event identity across linked Booking, Invoices, and Lead.
     * Never modifies paid_amount or Payment records.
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

        $dirty = false;
        if (!empty($invoice->client_name) && $booking->client_name !== $invoice->client_name) {
            $booking->client_name = $invoice->client_name;
            $dirty = true;
        }
        if (!empty($invoice->client_wa)) {
            $norm = self::normalizePhone($invoice->client_wa);
            if ($norm !== '' && $booking->client_wa_number !== $norm) {
                $booking->client_wa_number = $norm;
                $dirty = true;
            }
        }
        if ($invoice->client_address !== null && $booking->client_address !== $invoice->client_address) {
            $booking->client_address = $invoice->client_address;
            $dirty = true;
        }
        if (!empty($invoice->event_date)) {
            $invDateStr = $invoice->event_date instanceof \DateTimeInterface
                ? $invoice->event_date->format('Y-m-d')
                : substr((string) $invoice->event_date, 0, 10);
            $bkDateStr = $booking->event_date instanceof \DateTimeInterface
                ? $booking->event_date->format('Y-m-d')
                : substr((string) $booking->event_date, 0, 10);
            if ($invDateStr !== '' && $bkDateStr !== $invDateStr) {
                $booking->event_date = $invDateStr;
                $dirty = true;
            }
        }

        if ($dirty) {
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
     * Propagate updated Booking client/event identity to connected Invoices & Lead without touching payments.
     */
    public static function syncLinkedInvoicesFromBooking(int $ownerId, Booking $booking): void
    {
        if (Schema::hasTable('invoices')) {
            Invoice::where('user_id', $ownerId)
                ->where('booking_id', $booking->id)
                ->update([
                    'client_name' => $booking->client_name,
                    'client_wa' => $booking->client_wa_number,
                    'client_address' => $booking->client_address,
                    'event_date' => $booking->event_date ? $booking->event_date->format('Y-m-d') : null,
                ]);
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
