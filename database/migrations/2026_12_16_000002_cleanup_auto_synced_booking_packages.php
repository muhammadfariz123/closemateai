<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('studio_packages')) {
            return;
        }

        // RT-21: Clean up leftover auto-synced booking packages & test packages
        DB::table('studio_packages')
            ->where(function ($q) {
                $q->where('description', 'Otomatis ditarik dari data transaksi booking')
                  ->orWhereRaw("LOWER(name) LIKE 'tes %'")
                  ->orWhereRaw("LOWER(name) LIKE '%paket uji%'");
            })
            ->delete();
    }

    public function down(): void
    {
        // One-way cleanup of auto-synced test/custom booking packages
    }
};
