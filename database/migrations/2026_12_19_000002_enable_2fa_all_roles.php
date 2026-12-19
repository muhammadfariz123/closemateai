<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_enabled')) {
            try {
                $driver = DB::getDriverName();
                if ($driver === 'pgsql') {
                    DB::statement('ALTER TABLE users ALTER COLUMN two_factor_enabled SET DEFAULT true');
                } elseif ($driver === 'mysql') {
                    DB::statement('ALTER TABLE users MODIFY COLUMN two_factor_enabled TINYINT(1) NOT NULL DEFAULT 1');
                }
            } catch (\Throwable $e) {
                // Non-fatal if column default alteration is unsupported
            }

            DB::table('users')->update(['two_factor_enabled' => true]);
        }
    }

    public function down(): void
    {
        // Keep 2FA setting untouched on rollback
    }
};
