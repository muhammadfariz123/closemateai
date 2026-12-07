<?php

use App\Models\Booking;
use App\Models\Chat;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Services\StudioHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Normalize chats phone numbers and convert legacy 'Booking' status to 'Booked'
        if (Schema::hasTable('chats')) {
            Chat::orderBy('id')->chunk(200, function ($chats) {
                foreach ($chats as $chat) {
                    $dirty = false;
                    $norm = StudioHelper::normalizePhone($chat->client_wa_number);
                    if ($norm !== '' && $chat->client_wa_number !== $norm) {
                        $chat->client_wa_number = $norm;
                        $dirty = true;
                    }
                    if ($chat->status === 'Booking') {
                        $chat->status = 'Booked';
                        $dirty = true;
                    }
                    if ($dirty) {
                        $chat->saveQuietly();
                    }
                }
            });
        }

        // 2. Normalize bookings phone numbers and connect any unlinked bookings to their Lead
        if (Schema::hasTable('bookings')) {
            Booking::orderBy('id')->chunk(200, function ($bookings) {
                foreach ($bookings as $booking) {
                    $dirty = false;
                    $norm = StudioHelper::normalizePhone($booking->client_wa_number);
                    if ($norm !== '' && $booking->client_wa_number !== $norm) {
                        $booking->client_wa_number = $norm;
                        $dirty = true;
                    }
                    if ($dirty) {
                        $booking->saveQuietly();
                    }

                    if (!empty($booking->user_id)) {
                        StudioHelper::syncLeadForBooking((int) $booking->user_id, $booking, false);
                    }
                }
            });
        }

        // 3. Normalize invoices phone numbers
        if (Schema::hasTable('invoices')) {
            Invoice::orderBy('id')->chunk(200, function ($invoices) {
                foreach ($invoices as $inv) {
                    $norm = StudioHelper::normalizePhone($inv->client_wa);
                    if ($norm !== '' && $inv->client_wa !== $norm) {
                        $inv->client_wa = $norm;
                        $inv->saveQuietly();
                    }
                }
            });
        }

        // 4. Normalize quotations phone numbers
        if (Schema::hasTable('quotations')) {
            Quotation::orderBy('id')->chunk(200, function ($quotations) {
                foreach ($quotations as $q) {
                    $norm = StudioHelper::normalizePhone($q->phone);
                    if ($norm !== '' && $q->phone !== $norm) {
                        $q->phone = $norm;
                        $q->saveQuietly();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Phone normalization and lead linking are forward-only data hygiene fixes.
    }
};
