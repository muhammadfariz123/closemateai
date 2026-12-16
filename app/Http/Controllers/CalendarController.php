<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class CalendarController extends Controller
{
    public function export($token)
    {
        // UI-11 & SEC-05 & RT-12: Lookup studio owner strictly via token safely
        $hasCalCol = Schema::hasColumn('users', 'public_calendar_token');
        $owner = User::where(function ($q) use ($token, $hasCalCol) {
            if ($hasCalCol) {
                $q->where('public_calendar_token', $token)
                  ->orWhere('public_booking_token', $token);
            } else {
                $q->where('public_booking_token', $token);
            }
            $q->orWhere('webhook_secret', $token);
        })->first();

        if (!$owner) {
            abort(404, 'Feed kalender tidak ditemukan.');
        }

        $owner = $owner->getEffectiveOwner();
        $businessName = $owner->business_name ?: 'PENAPICT';

        $bookings = Booking::where('user_id', $owner->id)
            ->whereNotNull('event_date')
            ->where(function ($q) {
                $q->where('payment_status', '!=', 'Menunggu DP')
                  ->orWhere('paid_amount', '>', 0);
            })
            ->orderBy('event_date', 'asc')
            ->get();

        $ical = "BEGIN:VCALENDAR\r\n";
        $ical .= "VERSION:2.0\r\n";
        $ical .= "PRODID:-//{$businessName}//PENAPICT App//ID\r\n";
        $ical .= "CALSCALE:GREGORIAN\r\n";
        $ical .= "METHOD:PUBLISH\r\n";
        $ical .= "X-WR-CALNAME:" . $this->escapeIcalString("{$businessName} – Jadwal Acara") . "\r\n";
        $ical .= "X-WR-TIMEZONE:Asia/Jakarta\r\n";
        $ical .= "BEGIN:VTIMEZONE\r\n";
        $ical .= "TZID:Asia/Jakarta\r\n";
        $ical .= "BEGIN:STANDARD\r\n";
        $ical .= "TZOFFSETFROM:+0700\r\n";
        $ical .= "TZOFFSETTO:+0700\r\n";
        $ical .= "TZNAME:WIB\r\n";
        $ical .= "DTSTART:19700101T000000\r\n";
        $ical .= "END:STANDARD\r\n";
        $ical .= "END:VTIMEZONE\r\n";

        foreach ($bookings as $booking) {
            if (!$booking->event_date) {
                continue;
            }

            $ical .= "BEGIN:VEVENT\r\n";
            $ical .= "UID:booking-{$booking->id}@penapict.my.id\r\n";
            $ical .= "DTSTAMP:" . gmdate('Ymd\THis\Z', strtotime((string) ($booking->created_at ?: now()))) . "\r\n";

            try {
                $dateStr = Carbon::parse($booking->event_date)->format('Y-m-d');
            } catch (\Throwable $e) {
                continue;
            }
            $rawTime = trim((string) ($booking->akad_time ?: $booking->start_time ?: $booking->reception_time ?: ''));

            // UI-11: Emit timed event when akad/start/reception time exists (supports "08:00", "08.00", or "08.00-10.00")
            if ($rawTime !== '' && preg_match_all('/(\d{1,2})[:.](\d{2})/', $rawTime, $matches, PREG_SET_ORDER)) {
                $hour = str_pad((string) min(23, (int) $matches[0][1]), 2, '0', STR_PAD_LEFT);
                $min = str_pad((string) min(59, (int) $matches[0][2]), 2, '0', STR_PAD_LEFT);
                $startDt = Carbon::createFromFormat('Y-m-d H:i', "{$dateStr} {$hour}:{$min}", 'Asia/Jakarta');

                $endDt = $startDt->copy()->addHours(2);
                if (!empty($booking->end_time) && preg_match('/(\d{1,2})[:.](\d{2})/', (string) $booking->end_time, $em)) {
                    $eh = str_pad((string) min(23, (int) $em[1]), 2, '0', STR_PAD_LEFT);
                    $emi = str_pad((string) min(59, (int) $em[2]), 2, '0', STR_PAD_LEFT);
                    $parsedEnd = Carbon::createFromFormat('Y-m-d H:i', "{$dateStr} {$eh}:{$emi}", 'Asia/Jakarta');
                    if ($parsedEnd && $parsedEnd->greaterThan($startDt)) {
                        $endDt = $parsedEnd;
                    }
                } elseif (isset($matches[1])) {
                    $eh = str_pad((string) min(23, (int) $matches[1][1]), 2, '0', STR_PAD_LEFT);
                    $emi = str_pad((string) min(59, (int) $matches[1][2]), 2, '0', STR_PAD_LEFT);
                    $parsedEnd = Carbon::createFromFormat('Y-m-d H:i', "{$dateStr} {$eh}:{$emi}", 'Asia/Jakarta');
                    if ($parsedEnd && $parsedEnd->greaterThan($startDt)) {
                        $endDt = $parsedEnd;
                    }
                }

                $ical .= "DTSTART;TZID=Asia/Jakarta:" . $startDt->format('Ymd\THis') . "\r\n";
                $ical .= "DTEND;TZID=Asia/Jakarta:" . $endDt->format('Ymd\THis') . "\r\n";
            } else {
                $startDate = Carbon::parse($dateStr)->format('Ymd');
                $endDate = Carbon::parse($dateStr)->addDay()->format('Ymd');
                $ical .= "DTSTART;VALUE=DATE:" . $startDate . "\r\n";
                $ical .= "DTEND;VALUE=DATE:" . $endDate . "\r\n";
            }

            $summary = trim(($booking->client_name ?? 'Klien') . ' - ' . ($booking->package_name ?? 'Event'));
            $ical .= "SUMMARY:" . $this->escapeIcalString($summary) . "\r\n";

            if (!empty($booking->notes)) {
                $ical .= "DESCRIPTION:" . $this->escapeIcalString($booking->notes) . "\r\n";
            }
            if (!empty($booking->client_address)) {
                $ical .= "LOCATION:" . $this->escapeIcalString($booking->client_address) . "\r\n";
            }
            $ical .= "END:VEVENT\r\n";
        }

        $ical .= "END:VCALENDAR\r\n";

        return response($ical, 200)
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="jadwal-studio.ics"');
    }

    private function escapeIcalString($string)
    {
        return str_replace(
            ['\\', "\r\n", "\n", "\r", ',', ';'],
            ['\\\\', '\\n', '\\n', '\\n', '\\,', '\\;'],
            (string) $string
        );
    }
}
