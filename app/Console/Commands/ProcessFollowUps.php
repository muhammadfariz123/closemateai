<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProcessFollowUps extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:process-follow-ups';
    protected $description = 'Proses follow up otomatis berbasis jadwal harian per status';

    public function handle()
    {
        $users = \App\Models\User::where('fu_is_active', 1)->whereNotNull('fonnte_token')->get();
        
        foreach ($users as $user) {
            // Check Fonnte connection
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(10)->withHeaders([
                    'Authorization' => $user->fonnte_token
                ])->post('https://api.fonnte.com/device');
                $data = $response->json();
                
                if (!isset($data['device_status']) || $data['device_status'] !== 'connect') {
                    if ($user->wa_status == 'connected') {
                        $user->wa_status = 'disconnected';
                        $user->save();
                    }
                    continue; // Skip this user if WA is disconnected
                }
            } catch (\Exception $e) {
                continue;
            }

            $defaultTemplates = \App\Http\Controllers\FollowUpController::getDefaultTemplates();
            $oldDefault2 = 'Halo Kak {nama}, sekadar mengabarkan bahwa slot tanggal {tanggal} sedang ada beberapa calon pengantin lain yang menanyakan. Apakah Kakak mau keep slot dulu?';
            $oldDefault3 = 'Halo Kak {nama}, apakah ada opsi penyesuaian budget atau isi paket {paket} yang ingin disesuaikan dengan kebutuhan Kakak?';

            $tpl1 = !empty($user->fu_1_template) ? $user->fu_1_template : $defaultTemplates[1];
            $tpl2 = (!empty($user->fu_2_template) && $user->fu_2_template !== $oldDefault2) ? $user->fu_2_template : $defaultTemplates[2];
            $tpl3 = (!empty($user->fu_3_template) && $user->fu_3_template !== $oldDefault3) ? $user->fu_3_template : $defaultTemplates[3];

            $levels = [
                1 => [
                    'from' => 'Follow Up',
                    'to' => 'Done Follow-up 1',
                    'days' => $user->fu_1_days ?? 1,
                    'template' => $tpl1
                ],
                2 => [
                    'from' => 'Done Follow-up 1',
                    'to' => 'Done Follow-up 2',
                    'days' => $user->fu_2_days ?? 3,
                    'template' => $tpl2
                ],
                3 => [
                    'from' => 'Done Follow-up 2',
                    'to' => 'Done Follow-up 2',
                    'days' => $user->fu_3_days ?? 7,
                    'template' => $tpl3
                ]
            ];

            // Resolve {link} if needed
            $shareLink = '';
            if (!empty($user->price_list_links)) {
                $links = is_array($user->price_list_links) 
                    ? $user->price_list_links 
                    : json_decode((string)$user->price_list_links, true);
                if (!empty($links) && is_array($links)) {
                    $first = reset($links);
                    $shareLink = $first['url'] ?? ($first['link'] ?? '');
                }
            }
            if (empty($shareLink) && !empty($user->vendor_website)) {
                $shareLink = $user->vendor_website;
            }

            foreach ($levels as $level => $config) {
                // BUG-09: Scoped to user, skip Booked / Booking / Lost and any lead linked to a booking
                $dueChats = \App\Models\Chat::where('user_id', $user->id)
                    ->where('status', $config['from'])
                    ->whereNotIn('status', ['Booking', 'Booked', 'booking', 'booked', 'Lost'])
                    ->whereNotExists(function ($sub) use ($user) {
                        $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('bookings')
                            ->where('bookings.user_id', $user->id)
                            ->where(function ($link) {
                                $link->whereColumn('bookings.lead_id', 'chats.id')
                                     ->orWhereColumn('bookings.chat_id', 'chats.id');
                            });
                    })
                    ->where('updated_at', '<=', now()->subDays($config['days']))
                    ->get();
                
                $count = $dueChats->count();
                $sentCount = 0;

                if ($count > 0) {
                    $mainActivity = \App\Models\SystemActivity::create([
                        'title' => "Proses otomatis follow-up label " . $config['from'],
                        'desc' => "Sedang memproses otomatis...",
                        'type' => 'follow_up',
                        'user_id' => $user->id,
                        'actor' => 'Sistem',
                        'icon' => 'fa-clock-rotate-left',
                        'color' => 'purple'
                    ]);

                    foreach ($dueChats as $chat) {
                        $formattedEventDate = '-';
                        if (!empty($chat->event_date)) {
                            try {
                                $formattedEventDate = \Carbon\Carbon::parse($chat->event_date)->locale('id')->translatedFormat('j F Y');
                            } catch (\Throwable $e) {
                                $formattedEventDate = (string) $chat->event_date;
                            }
                        }
                        $message = $config['template'];
                        $message = str_replace('{nama}', $chat->client_name ?: $chat->client_wa_number, $message);
                        $message = str_replace('{paket}', $chat->package ?: '-', $message);
                        $message = str_replace('{tanggal}', $formattedEventDate, $message);
                        $message = str_replace('{link}', $shareLink ?: ($user->vendor_website ?? ''), $message);

                        try {
                            \Illuminate\Support\Facades\Http::withHeaders([
                                'Authorization' => $user->fonnte_token
                            ])->asForm()->post('https://api.fonnte.com/send', [
                                'target' => $chat->client_wa_number,
                                'message' => $message,
                            ]);
                            $sentCount++;

                            \App\Models\SystemActivity::create([
                                'title' => "Follow-up otomatis terkirim ke " . ($chat->client_name ?: $chat->client_wa_number),
                                'desc' => "Label \"" . $config['from'] . "\" -> \"" . $config['to'] . "\"",
                                'type' => 'follow_up',
                                'user_id' => $user->id,
                                'actor' => 'Sistem',
                                'icon' => 'fa-paper-plane',
                                'color' => 'orange'
                            ]);

                            if ($config['from'] != $config['to']) {
                                $chat->update(['status' => $config['to']]);
                            } else {
                                // Touch updated_at so it doesn't trigger again immediately tomorrow
                                $chat->touch();
                            }
                        } catch (\Exception $e) {
                            // skip
                        }
                    }

                    $skipped = $count - $sentCount;
                    $mainActivity->update([
                        'desc' => "$sentCount pesan terkirim otomatis, $skipped dilewati dari $count kontak"
                    ]);
                }
            }
        }
    }
}
