<?php

namespace App\Console\Commands;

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
        // 1. Structured Staging Log Mail entry (always logged at INFO level when MAIL_MAILER=log)
        if (preg_match_all('/Staging Log Mail \[([^\]]+)\]\s+Subject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6})/i', $decoded, $mLog, PREG_SET_ORDER)) {
            foreach ($mLog as $m) {
                $to = trim($m[1]);
                $otp = $m[2];
                if ($filterEmail === '' || str_contains(strtolower($to), $filterEmail)) {
                    $entries[] = ['email' => $to, 'otp' => $otp];
                }
            }
        }

        // 2. Fallback: raw Symfony MIME headers in log
        $pattern = '/Subject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6}).*?To:\s*([^\r\n<]+)/is';
        if (preg_match_all($pattern, $decoded, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $otp = $m[1];
                $to = trim($m[2]);
                if ($filterEmail === '' || str_contains(strtolower($to), $filterEmail)) {
                    $entries[] = ['email' => $to, 'otp' => $otp];
                }
            }
        }

        if (empty($entries)) {
            $revPattern = '/To:\s*([^\r\n<]+).*?Subject:\s*Kode Verifikasi 2FA PENAPICT:\s*(\d{6})/is';
            if (preg_match_all($revPattern, $decoded, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $to = trim($m[1]);
                    $otp = $m[2];
                    if ($filterEmail === '' || str_contains(strtolower($to), $filterEmail)) {
                        $entries[] = ['email' => $to, 'otp' => $otp];
                    }
                }
            }
        }

        if (empty($entries)) {
            $this->warn('Belum ditemukan kode OTP 2FA di storage/logs/laravel.log' . ($filterEmail ? " untuk {$filterEmail}" : '') . '.');
            return self::SUCCESS;
        }

        $recent = array_slice(array_reverse($entries), 0, 10);
        $this->table(['Email Tujuan', 'Kode OTP 6 Digit'], $recent);

        return self::SUCCESS;
    }
}
