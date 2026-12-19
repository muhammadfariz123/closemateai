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
            DB::table('users')
                ->whereNull('two_factor_enabled')
                ->orWhere('two_factor_enabled', false)
                ->update(['two_factor_enabled' => true]);
        }
    }

    public function down(): void
    {
        // Keep 2FA setting untouched on rollback
    }
};
