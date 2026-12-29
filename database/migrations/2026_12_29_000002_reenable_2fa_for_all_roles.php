<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    /**
     * Re-enable mandatory 2FA Email OTP for all accounts (Owner, Team Roles, and HRIS Employees)
     * in both staging and production, and invalidate existing sessions / remember tokens
     * so every login enforces email OTP verification (/2fa/verify).
     */
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_enabled')) {
            try {
                $driver = DB::getDriverName();
                if ($driver === 'pgsql') {
                    DB::statement('ALTER TABLE users ALTER COLUMN two_factor_enabled SET DEFAULT true');
                } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                    DB::statement('ALTER TABLE users MODIFY COLUMN two_factor_enabled TINYINT(1) NOT NULL DEFAULT 1');
                }
            } catch (\Throwable $e) {
            }

            DB::table('users')->update([
                'two_factor_enabled' => true,
                'two_factor_code' => null,
                'two_factor_expires_at' => null,
                'remember_token' => null,
            ]);
        }

        if (!app()->runningUnitTests() && Schema::hasTable('sessions')) {
            try {
                DB::table('sessions')->delete();
            } catch (\Throwable $e) {
            }
        }
    }

    public function down(): void
    {
        // Keep mandatory 2FA active on rollback
    }
};
