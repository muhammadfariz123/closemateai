<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Models\Message;
use App\Services\StudioHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatController extends Controller
{
    protected function getUser()
    {
        $user = auth()->user();
        return $user ? $user->getEffectiveOwner() : null;
    }

    /**
     * AMB-05: Keep Lead Status strictly a pipeline stage (never temperature like Hot/Warm/Cold Lead).
     */
    protected function normalizeLeadStageStatus(?string $status): string
    {
        $clean = trim(strip_tags((string) $status));
        $lower = strtolower($clean);
        if (
            $clean === '' ||
            in_array($lower, ['hot lead', 'warm lead', 'cold lead', 'hot', 'warm', 'cold'], true)
        ) {
            return 'New Inquiry';
        }
        if ($lower === 'new') {
            return 'New Inquiry';
        }
        if ($lower === 'follow-up' || $lower === 'follow up') {
            return 'Follow Up';
        }
        return $clean;
    }

    /**
     * AMB-05: Keep Lead Temperature strictly Hot / Warm / Cold.
     */
    protected function normalizeLeadScore(?string $score): string
    {
        $lower = strtolower(trim(strip_tags((string) $score)));
        if (str_contains($lower, 'hot')) {
            return 'Hot';
        }
        if (str_contains($lower, 'cold')) {
            return 'Cold';
        }
        return 'Warm';
    }

    public function getChats()
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json([]);
        }

        StudioHelper::syncUnlinkedBookingsToLeads($user->id);

        $chats = Chat::with(['messages' => function ($query) {
            $query->orderBy('created_at', 'desc')->take(1);
        }])->where('user_id', $user->id)
          ->orderBy('updated_at', 'desc')
          ->get()
          ->map(function ($c) {
              $c->status = $this->normalizeLeadStageStatus($c->status);
              $c->lead_score = $this->normalizeLeadScore($c->lead_score);
              return $c;
          });

        return response()->json($chats);
    }

    /**
     * BUG-09: Autocomplete Lead search endpoint for Booking & Invoice forms
     */
    public function searchLeads(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json([]);
        }

        StudioHelper::syncUnlinkedBookingsToLeads($user->id);

        $q = trim((string) $request->query('q', ''));
        $query = Chat::where('user_id', $user->id);
        if ($q !== '') {
            $qLower = '%' . mb_strtolower($q) . '%';
            $normalizedQ = StudioHelper::normalizePhone($q);
            $query->where(function ($sub) use ($qLower, $normalizedQ) {
                $sub->whereRaw('LOWER(COALESCE(client_name, \'\')) LIKE ?', [$qLower])
                    ->orWhereRaw('LOWER(COALESCE(client_wa_number, \'\')) LIKE ?', [$qLower]);
                if ($normalizedQ !== '') {
                    $sub->orWhere('client_wa_number', 'like', "%{$normalizedQ}%");
                }
            });
        }

        $leads = $query->orderByRaw("CASE WHEN status = 'Booked' THEN 1 ELSE 0 END ASC")
            ->orderBy('updated_at', 'desc')
            ->take(25)
            ->get([
                'id', 'client_name', 'client_wa_number', 'status', 'event_date', 'location', 'package', 'lead_score'
            ])
            ->map(function ($lead) {
                $norm = StudioHelper::normalizePhone($lead->client_wa_number);
                if ($norm !== '') {
                    $lead->client_wa_number = $norm;
                }
                $lead->status = $this->normalizeLeadStageStatus($lead->status);
                $lead->lead_score = $this->normalizeLeadScore($lead->lead_score);
                return $lead;
            });

        return response()->json($leads);
    }

    public function getMessages($chatId)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json([]);
        }

        $chat = Chat::findForOwner($user->id, $chatId);
        if (!$chat) {
            abort(404);
        }
        $this->authorize('view', $chat);
        $chat->status = $this->normalizeLeadStageStatus($chat->status);
        $chat->lead_score = $this->normalizeLeadScore($chat->lead_score);
        $messages = Message::where('chat_id', $chat->id)->orderBy('created_at', 'asc')->get();

        return response()->json([
            'chat' => $chat,
            'messages' => $messages,
        ]);
    }

    public function sendMessage(Request $request, $chatId)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false]);
        }

        $chat = Chat::findForOwner($user->id, $chatId);
        if (!$chat) {
            abort(404);
        }
        $this->authorize('update', $chat);
        $messageText = (string) $request->input('message', '');

        $message = Message::create([
            'chat_id' => $chat->id,
            'sender' => 'admin',
            'message' => $messageText,
        ]);

        if ($user->fonnte_token) {
            try {
                Http::withHeaders([
                    'Authorization' => $user->fonnte_token,
                ])->asForm()->post('https://api.fonnte.com/send', [
                    'target' => $chat->client_wa_number,
                    'message' => $messageText,
                    'countryCode' => '62',
                ]);
            } catch (\Exception $e) {
                Log::error('Fonnte Send Error (Admin): ' . $e->getMessage());
            }
        }

        if (!$chat->is_human_takeover) {
            $chat->is_human_takeover = true;
            $chat->save();
        }

        StudioHelper::logActivity(
            $user->id,
            'chat_out',
            'Balasan Admin Terkirim',
            "Membalas chat {$chat->client_name}",
            'fa-solid fa-paper-plane',
            'green',
            'Chat',
            (string) $chat->id,
            auth()->user()?->name
        );

        return response()->json(['success' => true, 'message' => $message, 'is_human_takeover' => $chat->is_human_takeover]);
    }

    public function toggleTakeover(Request $request, $chatId)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false]);
        }

        $chat = Chat::findForOwner($user->id, $chatId);
        if (!$chat) {
            abort(404);
        }
        $this->authorize('update', $chat);
        $chat->is_human_takeover = $request->input('is_takeover', false);

        if (!$chat->is_human_takeover) {
            $chat->ai_reply_count = 0;
        }

        $chat->save();

        StudioHelper::logActivity(
            $user->id,
            'Takeover',
            $chat->is_human_takeover ? 'Mengaktifkan Human Takeover' : 'Mengaktifkan Kembali AI',
            "Klien: " . ($chat->client_name ?: $chat->client_wa_number),
            $chat->is_human_takeover ? 'fa-solid fa-wrench' : 'fa-solid fa-robot',
            $chat->is_human_takeover ? 'orange' : 'purple',
            'Chat',
            (string) $chat->id,
            auth()->user()?->name
        );

        return response()->json(['success' => true, 'chat' => $chat]);
    }

    public function clearChatHistory(Request $request, $chatId)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false]);
        }

        $chat = Chat::findForOwner($user->id, $chatId);
        if (!$chat) {
            abort(404);
        }
        $this->authorize('update', $chat);
        Message::where('chat_id', $chat->id)->delete();

        $chat->ai_reply_count = 0;
        $chat->is_human_takeover = false;
        $chat->save();

        return response()->json(['success' => true, 'message' => 'Riwayat chat berhasil dihapus. AI akan menganggap ini sebagai percakapan baru.']);
    }

    public function setHandler(Request $request, $chatId)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false]);
        }

        $chat = Chat::findForOwner($user->id, $chatId);
        if (!$chat) {
            abort(404);
        }
        $this->authorize('update', $chat);
        $chat->handled_by = strip_tags((string) $request->input('handler', ''));
        $chat->save();

        $actorUser = auth()->user();
        $handlerName = $chat->handled_by ?: ($actorUser?->name ?: 'Admin');
        StudioHelper::logActivity(
            $user->id,
            'Handler',
            !empty($chat->handled_by) ? "Mengambil Handler Chat: " . ($chat->client_name ?: $chat->client_wa_number) : "Melepas Handler Chat: " . ($chat->client_name ?: $chat->client_wa_number),
            !empty($chat->handled_by) ? "Ditangani oleh {$handlerName}" : 'Chat kembali tanpa handler',
            !empty($chat->handled_by) ? 'fa-solid fa-user-plus' : 'fa-solid fa-user-minus',
            'grey',
            'Chat',
            (string) $chat->id,
            $actorUser?->name
        );

        return response()->json(['success' => true, 'chat' => $chat]);
    }

    public function editChat(Request $request, $chatId)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false]);
        }

        $chat = Chat::findForOwner($user->id, $chatId);
        if (!$chat) {
            abort(404);
        }
        $this->authorize('update', $chat);

        $fields = ['client_name', 'quick_notes', 'status', 'event_date', 'location', 'package', 'lead_score', 'client_wa_number'];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                if ($field === 'client_wa_number') {
                    $rawWa = trim((string) $val);
                    if ($rawWa !== '' && $rawWa !== '-') {
                        if (!StudioHelper::isValidPhone($rawWa)) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Nomor WhatsApp tidak valid. Gunakan format 08... atau +62... (minimal 9 digit).',
                            ], 422);
                        }
                        $val = StudioHelper::normalizePhone($rawWa);
                    } else {
                        $val = '';
                    }
                } elseif ($field === 'event_date') {
                    $rawDate = trim((string) $val);
                    if ($rawDate === '') {
                        $val = null;
                    } else {
                        try {
                            $val = \Carbon\Carbon::parse($rawDate)->format('Y-m-d');
                        } catch (\Throwable $e) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Format tanggal acara tidak valid.',
                            ], 422);
                        }
                    }
                } elseif ($field === 'status') {
                    $val = $this->normalizeLeadStageStatus((string) $val);
                } elseif ($field === 'lead_score') {
                    $val = $this->normalizeLeadScore((string) $val);
                } elseif (is_string($val)) {
                    $val = strip_tags(trim($val));
                }
                $chat->{$field} = $val;
            }
        }

        $chat->save();

        StudioHelper::logActivity(
            $user->id,
            'lead_updated',
            "Lead Diperbarui: {$chat->client_name}",
            "Memperbarui data lead {$chat->client_name} (Status: {$chat->status})",
            'fa-solid fa-user-pen',
            'blue',
            'Chat',
            (string) $chat->id,
            auth()->user()?->name
        );

        return response()->json(['success' => true, 'chat' => $chat]);
    }

    public function deleteChat(Request $request, $chatId)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false]);
        }

        $chat = Chat::findForOwner($user->id, $chatId);
        if (!$chat) {
            return response()->json(['success' => false, 'error' => 'Lead tidak ditemukan atau sudah dihapus.'], 404);
        }
        $this->authorize('delete', $chat);
        $clientName = $chat->client_name ?: $chat->client_wa_number;

        if (\Illuminate\Support\Facades\Schema::hasColumn('bookings', 'lead_id')) {
            \App\Models\Booking::where('user_id', $user->id)->where('lead_id', $chat->id)->update(['lead_id' => null]);
        }

        Message::where('chat_id', $chat->id)->delete();
        $chat->delete();

        StudioHelper::markActivitySubjectDeleted($user->id, 'Chat', (string) $chatId);
        StudioHelper::logActivity(
            $user->id,
            'lead_deleted',
            "Lead Dihapus: {$clientName}",
            "Menghapus data lead #{$chatId} ({$clientName})",
            'fa-regular fa-trash-can',
            'red',
            'Chat',
            (string) $chatId,
            auth()->user()?->name
        );

        return response()->json(['success' => true, 'message' => 'Lead dihapus']);
    }

    public function addChat(Request $request)
    {
        $user = $this->getUser();
        if (!$user) {
            return response()->json(['success' => false]);
        }

        $rawWa = trim((string) $request->input('client_wa_number', ''));
        if (!StudioHelper::isValidPhone($rawWa)) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp wajib diisi dan valid (gunakan format 08... atau +62..., minimal 9 digit).',
            ], 422);
        }

        $chat = new Chat();
        $chat->user_id = $user->id;

        $fields = ['client_wa_number', 'client_name', 'status', 'event_date', 'location', 'package', 'lead_score'];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                if ($field === 'client_wa_number') {
                    $val = StudioHelper::normalizePhone((string) $val);
                } elseif ($field === 'event_date') {
                    $rawDate = trim((string) $val);
                    if ($rawDate === '') {
                        $val = null;
                    } else {
                        try {
                            $val = \Carbon\Carbon::parse($rawDate)->format('Y-m-d');
                        } catch (\Throwable $e) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Format tanggal acara tidak valid.',
                            ], 422);
                        }
                    }
                } elseif ($field === 'status') {
                    $val = $this->normalizeLeadStageStatus((string) $val);
                } elseif ($field === 'lead_score') {
                    $val = $this->normalizeLeadScore((string) $val);
                } elseif (is_string($val)) {
                    $val = strip_tags(trim($val));
                }
                $chat->{$field} = $val;
            }
        }
        $chat->client_wa_number = StudioHelper::normalizePhone($rawWa);
        $chat->status = $this->normalizeLeadStageStatus($chat->status);
        $chat->lead_score = $this->normalizeLeadScore($chat->lead_score);

        $chat->save();

        StudioHelper::logActivity(
            $user->id,
            'lead_created',
            "Lead Baru: {$chat->client_name}",
            "Menambahkan lead manual {$chat->client_name} ({$chat->client_wa_number})",
            'fa-solid fa-user-plus',
            'purple',
            'Chat',
            (string) $chat->id,
            auth()->user()?->name
        );

        return response()->json(['success' => true, 'chat' => $chat]);
    }
}
