<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class StagingOtpCommand extends Command
{
    protected $signature = 'staging:otp {email? : Filter kode OTP untuk email tertentu}';
    protected $description = 'Tampilkan kode OTP 2FA terbaru dari log mailer lokal/staging (diblokir di produksi)';

    public function handle(): int
    {
        $appUrl = strtolower((string) config('app.url'));
        if (app()->environment('production') || str_contains($appUrl, 'penapict.my.id')) {
            $this->error('DIBLOKIR: staging:otp tidak boleh dijalankan pada environment produksi.');
            return self::FAILURE;
        }

        $logPath = storage_path('logs/laravel.log');
        if (!File::exists($logPath)) {
            $this->warn('Belum ada file log di storage/logs/laravel.log.');
            return self::SUCCESS;
        }

        $raw = File::get($logPath);
        $decoded = quoted_printable_decode($raw);
        $filterEmail = strtolower(trim((string) $this->argument('email')));

        $entries = [];
        $seen = [];

        $addEntry = function (string $email, string $otp, string $rawTime, int $offset) use (&$entries, &$seen, $filterEmail): void {
            $cleanEmail = trim($email);
            if (preg_match('/<([^>\s]+@[^>\s]+)>/', $cleanEmail, $em)) {
                $cleanEmail = trim($em[1]);
            } else {
                $cleanEmail = trim($cleanEmail, " \t\n\r\0\x0B\"'<>");
            }
            if ($cleanEmail === '') {
                return;
            }
            if ($filterEmail !== '' && !str_contains(strtolower($cleanEmail), $filterEmail)) {
                return;
            }

            $dedupKey = strtolower($cleanEmail) . '|' . $otp . '|' . $rawTime;
            if (isset($seen[$dedupKey])) {
                return;
            }
            $seen[$dedupKey] = true;

            $ts = 0;
            $timeDisplay = '-';
            if ($rawTime !== '') {
                try {
                    $dt = Carbon::createFromFormat('Y-m-d H:i:s', $rawTime, 'Asia/Jakarta');
                    $ts = $dt->timestamp;
                    $timeDisplay = $dt->locale('id')->translatedFormat('d M Y, H:i:s');
                } catch (\Throwable $e) {
                    $timeDisplay = $rawTime;
                }
            }

            $entries[] = [
                'ts' => $ts,
                'offset' => $offset,
                'time' => $timeDisplay,
                'email' => $cleanEmail,
                'otp' => $otp,
            ];
        };

        // 1. Primary structured log entries (include exact Laravel [YYYY-MM-DD HH:MM:SS] timestamp)
        $logPattern = '/(?:\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\][^\r\n]*)?Staging Log Mail \[([^\]]+)\]\s+Subject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6})/i';
        if (preg_match_all($logPattern, $decoded, $mLog, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($mLog as $m) {
                $rawTime = trim((string) ($m[1][0] ?? ''));
                $to = (string) $m[2][0];
                $otp = (string) $m[3][0];
                $offset = (int) $m[0][1];
                $addEntry($to, $otp, $rawTime, $offset);
            }
        }

        // 2. Fallback: raw Symfony MIME headers (only used if primary entries weren't logged)
        if (empty($entries)) {
            $mimePattern = '/(?:\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\][^\r\n]*\r?\n)?(?:From:[^\r\n]*\r?\n)?To:\s*([^\r\n]+)\r?\nSubject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6})/i';
            if (preg_match_all($mimePattern, $decoded, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    $rawTime = trim((string) ($m[1][0] ?? ''));
                    $to = (string) $m[2][0];
                    $otp = (string) $m[3][0];
                    $offset = (int) $m[0][1];
                    $addEntry($to, $otp, $rawTime, $offset);
                }
            }
        }

        if (empty($entries)) {
            $this->warn('Belum ditemukan kode OTP 2FA di storage/logs/laravel.log' . ($filterEmail ? " untuk {$filterEmail}" : '') . '.');
            return self::SUCCESS;
        }

        // Sort strictly newest-first (timestamp DESC, then file byte offset DESC)
        usort($entries, function (array $a, array $b): int {
            if ($a['ts'] !== $b['ts']) {
                return $b['ts'] <=> $a['ts'];
            }
            return $b['offset'] <=> $a['offset'];
        });

        $recent = array_slice($entries, 0, 10);
        $rows = [];
        foreach ($recent as $idx => $item) {
            $rows[] = [
                $idx + 1,
                $item['time'],
                $item['email'],
                $item['otp'],
            ];
        }

        $this->table(['No', 'Waktu (WIB)', 'Email Tujuan', 'Kode OTP 6 Digit'], $rows);

        return self::SUCCESS;
    }
}
