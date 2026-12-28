<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    /**
     * Temporarily disable 2FA OTP requirement for all accounts so the client
     * can sign in smoothly and audit all menus end-to-end.
     * Can be re-enabled anytime from Settings ("Verifikasi 2 Langkah") or by migration.
     */
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_enabled')) {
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
