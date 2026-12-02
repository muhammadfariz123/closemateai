<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\Request;

class ProgressController extends Controller
{
    public function showPublic($token)
    {
        // SEC-05: Match dedicated public_progress_token first; fallback to uuid only if no dedicated token was assigned
        $booking = Booking::where('public_progress_token', $token)->first();
        if (!$booking) {
            $booking = Booking::whereNull('public_progress_token')->where('uuid', $token)->first();
        }
        if (!$booking) {
            abort(404, 'Halaman progres acara tidak ditemukan.');
        }

        $owner = \App\Models\User::find($booking->user_id);
        return view('progress', compact('booking', 'owner'));
    }
}
