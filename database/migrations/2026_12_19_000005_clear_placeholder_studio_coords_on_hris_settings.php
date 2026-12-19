<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (!Schema::hasTable('hris_settings')) {
            return;
        }

        // BUG-25: Clear legacy default Jakarta/Monas placeholder coordinates so Owner sets real studio GPS
        DB::table('hris_settings')
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereBetween('studio_lat', [-6.2001, -6.1999])
                        ->whereBetween('studio_lng', [106.8165, 106.8168]);
                })->orWhere(function ($sub) {
                    $sub->whereBetween('studio_lat', [-6.1755, -6.1752])
                        ->whereBetween('studio_lng', [106.8270, 106.8273]);
                });
            })
            ->update([
                'studio_lat' => 0,
                'studio_lng' => 0,
            ]);
    }

    public function down(): void
    {
        // Do not restore placeholder Jakarta/Monas coordinates
    }
};
