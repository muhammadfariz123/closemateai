<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProgressController extends Controller
{
    public function showPublic($token)
    {
        // SEC-05 & RT-19: Match dedicated public_progress_token first; only compare uuid column if valid UUID
        $booking = Booking::where('public_progress_token', $token)->first();
        if (!$booking && Str::isUuid((string) $token)) {
            $booking = Booking::whereNull('public_progress_token')->where('uuid', $token)->first();
        }
        if (!$booking) {
            abort(404, 'Halaman progres acara tidak ditemukan.');
        }

        $owner = \App\Models\User::find($booking->user_id);
        return view('progress', compact('booking', 'owner'));
    }
}
