<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Models\User;

class SettingsController extends Controller
{
    private function getUser()
    {
        return Auth::user() ?? User::first();
    }

    public function index()
    {
        $user = $this->getUser();
        return view('settings', compact('user'));
    }

    public function saveToken(Request $request)
    {
        $request->validate([
            'fonnte_token' => 'required|string'
        ]);

        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found']);
        }

        $user->fonnte_token = $request->fonnte_token;
        
        // Generate a webhook secret if not exists
        if (!$user->webhook_secret) {
            $user->webhook_secret = Str::random(32);
        }
        
        $user->save();

        return response()->json(['success' => true, 'message' => 'Token tersimpan']);
    }

    public function getDevice()
    {
        $user = $this->getUser();
        if (!$user || !$user->fonnte_token) {
            return response()->json(['success' => false, 'message' => 'Token not found']);
        }

        try {
            $response = Http::timeout(10)->withHeaders([
                'Authorization' => $user->fonnte_token
            ])->post('https://api.fonnte.com/device');

            $data = $response->json();

            if (isset($data['status']) && $data['status'] == false && isset($data['reason']) && str_contains(strtolower($data['reason']), 'rate limit')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terlalu banyak permintaan ke Fonnte. Silakan tunggu 1 menit lalu coba klik "Tampilkan QR" lagi.',
                    'data' => $data
                ]);
            }

            if (isset($data['device_status']) && $data['device_status'] == 'connect') {
                $user->wa_status = 'connected';
                if (isset($data['device'])) {
                    $user->wa_number = $data['device'];
                }
                $user->save();
            } elseif (request()->query('get_qr') == '1') {
                $qrResponse = Http::timeout(10)->withHeaders([
                    'Authorization' => $user->fonnte_token
                ])->post('https://api.fonnte.com/qr');
                
                $qrData = $qrResponse->json();
                if (isset($qrData['url'])) {
                    $data['qr'] = $qrData['url'];
                } elseif (isset($qrData['status']) && $qrData['status'] == false) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal mengambil QR dari Fonnte: ' . ($qrData['reason'] ?? 'Unknown error')
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $data
            ]);
        } catch (\Exception $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'cURL error 28') || str_contains($msg, 'timeout')) {
                $msg = 'Koneksi ke Fonnte timeout (server Fonnte sedang sibuk). Silakan tunggu sebentar dan coba lagi.';
            }
            return response()->json(['success' => false, 'message' => $msg]);
        }
    }

    public function disconnect()
    {
        $user = $this->getUser();
        if (!$user || !$user->fonnte_token) {
            return response()->json(['success' => false, 'message' => 'Token not found']);
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => $user->fonnte_token
            ])->post('https://api.fonnte.com/disconnect');

            $user->wa_status = 'disconnected';
            $user->wa_number = null;
            // $user->fonnte_token = null; // optional: keep token, just disconnect
            $user->save();

            return response()->json(['success' => true, 'message' => 'Disconnected successfully']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function saveNotifications(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found']);
        }

        $user->notification_number = $request->notification_number;
        $user->owner_whatsapp = $request->owner_whatsapp;
        $user->notify_hot_lead = $request->boolean('notify_hot_lead');
        $user->notify_human_takeover = $request->boolean('notify_human_takeover');
        
        $user->save();

        return response()->json(['success' => true, 'message' => 'Notifikasi tersimpan']);
    }

    public function saveBusinessProfile(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found']);
        }

        $user->business_name = $request->business_name;
        $user->business_wa_number = $request->business_wa_number;
        $user->name = $request->name; // Owner Name
        $user->email = $request->email;
        $user->category = $request->category;
        $user->business_description = $request->business_description;

        // Rekening Bank Resmi (Transfer DP & Invoice)
        if ($request->has('bank_name')) {
            $user->bank_name = $request->input('bank_name');
        }
        if ($request->has('bank_account_number')) {
            $user->bank_account_number = $request->input('bank_account_number');
        }
        if ($request->has('bank_account_name')) {
            $user->bank_account_name = $request->input('bank_account_name');
        }

        // Rekening Bank 2 (Opsional)
        if ($request->has('bank_name_2')) {
            $user->bank_name_2 = $request->input('bank_name_2');
        }
        if ($request->has('bank_account_number_2')) {
            $user->bank_account_number_2 = $request->input('bank_account_number_2');
        }
        if ($request->has('bank_account_name_2')) {
            $user->bank_account_name_2 = $request->input('bank_account_name_2');
        }

        // Persentase DP (%) untuk Form Booking Publik
        if ($request->has('dp_percentage')) {
            $user->dp_percentage = floatval($request->input('dp_percentage', 20));
        }
        
        $user->save();

        return response()->json(['success' => true, 'message' => 'Business profile dan informasi rekening berhasil disimpan']);
    }

    public function saveThemeColor(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found']);
        }

        $color = $request->input('theme_color', '#4472c4');
        $owner = $user->getEffectiveOwner();
        $owner->theme_color = $color;
        $owner->save();

        if ($user->id !== $owner->id) {
            $user->theme_color = $color;
            $user->save();
        }

        \App\Models\HrisSetting::where('user_id', $owner->id)->update(['theme_color' => $color]);

        return response()->json(['success' => true, 'theme_color' => $color, 'message' => 'Warna tema aplikasi berhasil diperbarui!']);
    }
}
