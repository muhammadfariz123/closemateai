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

        // 1. Structured Staging Log Mail entries with timestamp
        if (preg_match_all(
            '/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]\s+[^\r\n]*?Staging Log Mail \[([^\]]+)\]\s+Subject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6})/mi',
            $decoded,
            $mLog,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE
        )) {
            foreach ($mLog as $m) {
                $entries[] = [
                    'ts' => $m[1][0],
                    'email' => $this->extractEmail($m[2][0]),
                    'otp' => $m[3][0],
                    'offset' => (int) $m[0][1],
                    'priority' => 2,
                ];
            }
        }

        // 2. Raw Symfony MIME log blocks (only used if a given email+otp wasn't already captured cleanly)
        $mimePatterns = [
            '/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]\s+[^\r\n]*?From:[^\r\n]*\r?\nTo:\s*([^\r\n]+)\r?\nSubject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6})/mi',
            '/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]\s+[^\r\n]*?Subject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6})\r?\nTo:\s*([^\r\n]+)/mi',
        ];
        foreach ($mimePatterns as $idx => $pattern) {
            if (preg_match_all($pattern, $decoded, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                foreach ($matches as $m) {
                    $ts = $m[1][0];
                    $emailRaw = $idx === 0 ? $m[2][0] : $m[3][0];
                    $otp = $idx === 0 ? $m[3][0] : $m[2][0];
                    $entries[] = [
                        'ts' => $ts,
                        'email' => $this->extractEmail($emailRaw),
                        'otp' => $otp,
                        'offset' => (int) $m[0][1],
                        'priority' => 1,
                    ];
                }
            }
        }

        // Deduplicate & apply email filter
        $seen = [];
        $unique = [];
        // Prefer priority 2 over priority 1 for same timestamp+email+otp
        usort($entries, function ($a, $b) {
            $cmp = strcmp($b['ts'], $a['ts']);
            if ($cmp !== 0) {
                return $cmp;
            }
            if ($b['priority'] !== $a['priority']) {
                return $b['priority'] <=> $a['priority'];
            }
            return $b['offset'] <=> $a['offset'];
        });

        foreach ($entries as $entry) {
            $emailLower = strtolower($entry['email']);
            if ($filterEmail !== '' && !str_contains($emailLower, $filterEmail)) {
                continue;
            }
            $dedupeKey = $entry['ts'] . '|' . $emailLower . '|' . $entry['otp'];
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            $seen[$dedupeKey] = true;
            $unique[] = $entry;
        }

        if (empty($unique)) {
            $this->warn('Belum ditemukan kode OTP 2FA di storage/logs/laravel.log' . ($filterEmail ? " untuk {$filterEmail}" : '') . '.');
            return self::SUCCESS;
        }

        $recent = array_slice($unique, 0, 10);
        $now = Carbon::now('Asia/Jakarta');
        $rows = [];
        foreach ($recent as $index => $item) {
            $no = $index + 1;
            $timeDisplay = $item['ts'] . ' WIB';
            $statusNote = $index === 0 ? 'TERBARU' : 'Lama';
            try {
                $dt = Carbon::createFromFormat('Y-m-d H:i:s', $item['ts'], 'Asia/Jakarta');
                $timeDisplay = $dt->format('d/m/Y H:i:s') . ' WIB';
                $diffText = $dt->locale('id')->diffForHumans($now);
                $statusNote = $index === 0 ? "TERBARU ({$diffText})" : $diffText;
            } catch (\Throwable $e) {
            }

            $rows[] = [
                'no' => $no,
                'waktu' => $timeDisplay,
                'email' => $item['email'],
                'otp' => $item['otp'],
                'status' => $statusNote,
            ];
        }

        $this->line('Daftar Kode OTP 2FA Staging (diurutkan dari No. 1 = TERBARU ke paling lama):');
        $this->table(['No.', 'Waktu (WIB)', 'Email Tujuan', 'Kode OTP 6 Digit', 'Keterangan'], $rows);

        return self::SUCCESS;
    }

    protected function extractEmail(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('/<([^>]+@[^>]+)>/', $raw, $m)) {
            return strtolower(trim($m[1]));
        }
        return trim($raw, " \t\n\r\0\x0B\"'");
    }
}
