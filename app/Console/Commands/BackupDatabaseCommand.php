<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'db:backup-daily {--keep=14 : Number of daily backups to retain}';
    protected $description = 'Create an automated daily JSON/SQLite backup of the database in storage/app/backups/daily';

    public function handle(): int
    {
        $backupDir = storage_path('app/backups/daily');
        if (!File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true, true);
        }

        $timestamp = now('Asia/Jakarta')->format('Y-m-d_His');
        $connection = config('database.default');

        if ($connection === 'sqlite') {
            $dbPath = config('database.connections.sqlite.database');
            if ($dbPath && File::exists($dbPath)) {
                $dest = $backupDir . DIRECTORY_SEPARATOR . "backup_{$timestamp}.sqlite";
                File::copy($dbPath, $dest);
                $this->pruneOldBackups($backupDir, (int) $this->option('keep'));
                $this->info("SQLite backup created: {$dest}");
                return self::SUCCESS;
            }
        }

        $tables = [];
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            $rows = DB::select('SHOW TABLES');
            foreach ($rows as $row) {
                $arr = (array) $row;
                $tables[] = reset($arr);
            }
        } else {
            $tables = Schema::getTableListing();
        }

        $dump = [
            'created_at' => now('Asia/Jakarta')->toIso8601String(),
            'connection' => $connection,
            'tables' => [],
        ];

        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $dump['tables'][$table] = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
        }

        $dest = $backupDir . DIRECTORY_SEPARATOR . "backup_{$timestamp}.json.gz";
        File::put($dest, gzencode(json_encode($dump, JSON_UNESCAPED_UNICODE), 6));

        $this->pruneOldBackups($backupDir, (int) $this->option('keep'));
        $this->info("Database backup created: {$dest}");

        return self::SUCCESS;
    }

    private function pruneOldBackups(string $dir, int $keep): void
    {
        if ($keep <= 0) {
            return;
        }
        $files = collect(File::files($dir))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->values();

        foreach ($files->slice($keep) as $oldFile) {
            File::delete($oldFile->getPathname());
        }
    }
}
