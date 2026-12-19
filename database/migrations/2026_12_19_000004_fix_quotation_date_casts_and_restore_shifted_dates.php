<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (!Schema::hasTable('quotations')) {
            return;
        }

        // Normalize any ISO/timestamp date strings in quotations and sync any converted booking date discrepancy
        $quotations = DB::table('quotations')->get(['id', 'booking_id', 'event_date', 'valid_until']);
        foreach ($quotations as $q) {
            $updates = [];

            foreach (['event_date', 'valid_until'] as $col) {
                $raw = $q->{$col};
                if (!is_string($raw) || trim($raw) === '') {
                    continue;
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}T/', $raw)) {
                    try {
                        $updates[$col] = Carbon::parse($raw)->timezone('Asia/Jakarta')->format('Y-m-d');
                    } catch (\Throwable $e) {
                    }
                }
            }

            if (!empty($q->booking_id) && Schema::hasTable('bookings')) {
                $booking = DB::table('bookings')->where('id', $q->booking_id)->first(['event_date']);
                if ($booking && !empty($booking->event_date)) {
                    $bDate = substr((string) $booking->event_date, 0, 10);
                    $qDate = substr((string) ($updates['event_date'] ?? $q->event_date ?? ''), 0, 10);
                    if ($bDate !== '' && $qDate !== '' && $qDate < $bDate) {
                        try {
                            $diff = Carbon::parse($qDate)->diffInDays(Carbon::parse($bDate), false);
                            if ($diff >= 1 && $diff <= 7) {
                                $updates['event_date'] = $bDate;
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                }
            }

            if (!empty($updates)) {
                DB::table('quotations')->where('id', $q->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Forward-only date normalization
    }
};
