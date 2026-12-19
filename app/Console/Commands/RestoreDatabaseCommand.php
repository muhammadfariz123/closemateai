<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class RestoreDatabaseCommand extends Command
{
    protected $signature = 'db:restore {backup_id? : ID dari tabel database_backups atau path file .json.gz (kosongkan untuk terbaru)} {--force : Wajib diisi di non-testing environment}';
    protected $description = 'Pulihkan data database dari snapshot backup otomatis (.json.gz / database_backups)';

    public function handle(): int
    {
        if (app()->environment('production') && !$this->option('force')) {
            $this->error('DIBLOKIR: gunakan --force secara eksplisit untuk menjalankan pemulihan di server produksi.');
            return self::FAILURE;
        }

        $target = $this->argument('backup_id');
        $dump = null;

        if ($target && File::exists($target)) {
            $raw = File::get($target);
            $decoded = str_ends_with($target, '.gz') ? @gzdecode($raw) : $raw;
            $dump = $decoded ? json_decode($decoded, true) : null;
        } elseif (Schema::hasTable('database_backups')) {
            $backup = $target
                ? DatabaseBackup::find($target)
                : DatabaseBackup::orderByDesc('id')->first();

            if ($backup) {
                $binary = base64_decode($backup->payload_base64, true);
                $decoded = $binary !== false ? @gzdecode($binary) : null;
                $dump = $decoded ? json_decode($decoded, true) : null;
            }
        }

        if (!is_array($dump) || empty($dump['tables']) || !is_array($dump['tables'])) {
            $this->error('Snapshot backup tidak ditemukan atau tidak valid.');
            return self::FAILURE;
        }

        $restoredCounts = self::restoreDump($dump);
        $total = array_sum($restoredCounts);
        $this->info("Pemulihan berhasil: {$total} baris dipulihkan pada " . count($restoredCounts) . " tabel.");

        return self::SUCCESS;
    }

    /**
     * Restore rows cleanly using upsert/insert without dropping schema or resetting IDs.
     */
    public static function restoreDump(array $dump): array
    {
        $tables = $dump['tables'] ?? [];
        $skip = ['migrations', 'database_backups', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];
        $restored = [];

        // Restore parent tables first to satisfy PostgreSQL foreign-key constraints
        $priorityOrder = ['users', 'bookings', 'chats', 'quotations', 'invoices', 'hris_employees', 'stock_items'];
        uksort($tables, function ($a, $b) use ($priorityOrder) {
            $pa = array_search($a, $priorityOrder, true);
            $pb = array_search($b, $priorityOrder, true);
            $pa = $pa === false ? 999 : $pa;
            $pb = $pb === false ? 999 : $pb;
            return $pa === $pb ? strcmp((string) $a, (string) $b) : ($pa <=> $pb);
        });

        DB::transaction(function () use ($tables, $skip, &$restored) {
            foreach ($tables as $table => $rows) {
                if (in_array($table, $skip, true) || !Schema::hasTable($table) || !is_array($rows) || empty($rows)) {
                    continue;
                }

                $columns = Schema::getColumnListing($table);
                $hasId = in_array('id', $columns, true);
                $count = 0;

                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $filtered = array_intersect_key($row, array_flip($columns));
                    if (empty($filtered)) {
                        continue;
                    }
                    if ($hasId && array_key_exists('id', $filtered) && $filtered['id'] !== null && $filtered['id'] !== '') {
                        DB::table($table)->updateOrInsert(['id' => $filtered['id']], $filtered);
                    } else {
                        DB::table($table)->insertOrIgnore($filtered);
                    }
                    $count++;
                }

                $restored[$table] = $count;

                if (DB::getDriverName() === 'pgsql' && $hasId) {
                    $seqRow = DB::selectOne("SELECT pg_get_serial_sequence(?, 'id') AS seq", [$table]);
                    if (!empty($seqRow?->seq)) {
                        DB::statement("SELECT setval(?, COALESCE((SELECT MAX(id) FROM \"{$table}\"), 1), true)", [$seqRow->seq]);
                    }
                }
            }
        });

        return $restored;
    }
}
