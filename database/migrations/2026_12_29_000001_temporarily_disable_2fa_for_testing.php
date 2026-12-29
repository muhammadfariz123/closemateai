<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    /**
     * Temporarily disable 2FA Email OTP for all accounts in both staging and production
     * so end-to-end QA testing can proceed smoothly across all menus and roles.
     * Re-enable anytime via Settings ("Verifikasi 2 Langkah") or follow-up migration.
     */
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_enabled')) {
            try {
                $driver = DB::getDriverName();
                if ($driver === 'pgsql') {
                    DB::statement('ALTER TABLE users ALTER COLUMN two_factor_enabled SET DEFAULT false');
                } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                    DB::statement('ALTER TABLE users MODIFY COLUMN two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0');
                }
            } catch (\Throwable $e) {
            }

            DB::table('users')->update([
                'two_factor_enabled' => false,
                'two_factor_code' => null,
                'two_factor_expires_at' => null,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_enabled')) {
            DB::table('users')->update(['two_factor_enabled' => true]);
        }
    }
};
