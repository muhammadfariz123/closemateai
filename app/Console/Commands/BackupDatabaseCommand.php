<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'db:backup-daily {--keep=14 : Number of daily backups to retain} {--if-missing-today : Skip if a backup for today already exists} {--manual : Mark backup as manually triggered}';
    protected $description = 'Create an automated daily JSON.GZ backup of the database on disk and in database_backups table';

    public function handle(): int
    {
        $keep = max(1, (int) $this->option('keep'));
        $isAutomatic = !$this->option('manual');
        $todayPrefix = now('Asia/Jakarta')->format('Y-m-d');

        if ($this->option('if-missing-today') && Schema::hasTable('database_backups')) {
            $existsToday = DatabaseBackup::where('filename', 'like', "backup_{$todayPrefix}_%")->exists();
            if ($existsToday) {
                $this->info("Daily backup for {$todayPrefix} already exists. Skipping.");
                return self::SUCCESS;
            }
        }

        $backupDir = storage_path('app/backups/daily');
        if (!File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true, true);
        }

        $timestamp = now('Asia/Jakarta')->format('Y-m-d_His');
        $connection = config('database.default');
        $driver = DB::getDriverName();

        $tables = $this->listTables($driver);
        $excludedTables = ['database_backups', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

        $dump = [
            'created_at' => now('Asia/Jakarta')->toIso8601String(),
            'connection' => $connection,
            'driver' => $driver,
            'tables' => [],
        ];

        $summary = [];
        foreach ($tables as $table) {
            if (in_array($table, $excludedTables, true) || !Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
            $dump['tables'][$table] = $rows;
            $summary[$table] = count($rows);
        }

        $gzipped = gzencode(json_encode($dump, JSON_UNESCAPED_UNICODE), 6);
        $filename = "backup_{$timestamp}.json.gz";
        $dest = $backupDir . DIRECTORY_SEPARATOR . $filename;
        File::put($dest, $gzipped);

        if ($connection === 'sqlite') {
            $dbPath = config('database.connections.sqlite.database');
            if ($dbPath && File::exists($dbPath) && $dbPath !== ':memory:') {
                File::copy($dbPath, $backupDir . DIRECTORY_SEPARATOR . "backup_{$timestamp}.sqlite");
            }
        }

        if (Schema::hasTable('database_backups')) {
            $actor = auth()->check() ? (auth()->user()->name ?: auth()->user()->email) : 'Sistem Otomatis';
            DatabaseBackup::create([
                'filename' => $filename,
                'driver' => $driver,
                'size_bytes' => strlen($gzipped),
                'summary' => [
                    'users' => $summary['users'] ?? 0,
                    'bookings' => $summary['bookings'] ?? 0,
                    'invoices' => $summary['invoices'] ?? 0,
                    'quotations' => $summary['quotations'] ?? 0,
                    'financial_expenses' => $summary['financial_expenses'] ?? 0,
                    'system_activities' => $summary['system_activities'] ?? 0,
                ],
                'payload_base64' => base64_encode($gzipped),
                'is_automatic' => $isAutomatic,
                'created_by' => $isAutomatic ? 'Scheduler / Deploy Guard' : $actor,
            ]);

            $oldIds = DatabaseBackup::orderByDesc('id')->skip($keep)->take(1000)->pluck('id');
            if ($oldIds->isNotEmpty()) {
                DatabaseBackup::whereIn('id', $oldIds)->delete();
            }
        }

        $this->pruneOldBackups($backupDir, $keep);
        $this->info("Database backup created: {$dest}");

        return self::SUCCESS;
    }

    private function listTables(string $driver): array
    {
        if ($driver === 'mysql') {
            return collect(DB::select('SHOW TABLES'))
                ->map(function ($row) {
                    $arr = (array) $row;
                    return (string) reset($arr);
                })
                ->all();
        }

        if ($driver === 'pgsql') {
            return collect(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"))
                ->pluck('tablename')
                ->map(fn ($t) => (string) $t)
                ->all();
        }

        return collect(Schema::getTableListing())
            ->map(function ($t) {
                $name = (string) $t;
                return str_contains($name, '.') ? explode('.', $name, 2)[1] : $name;
            })
            ->unique()
            ->values()
            ->all();
    }

    private function pruneOldBackups(string $dir, int $keep): void
    {
        if ($keep <= 0 || !File::isDirectory($dir)) {
            return;
        }
        $files = collect(File::files($dir))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->values();

        foreach ($files->slice($keep * 2) as $oldFile) {
            File::delete($oldFile->getPathname());
        }
    }
}
