<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            if (Schema::hasColumn('users', 'vendor_address')) {
                DB::table('users')
                    ->whereRaw("LOWER(COALESCE(vendor_address, '')) LIKE '%kombas purwokerto%'")
                    ->update(['vendor_address' => '']);
            }
            if (Schema::hasColumn('users', 'business_name')) {
                DB::table('users')
                    ->whereRaw("LOWER(COALESCE(business_name, '')) LIKE '%fariz hidayat%'")
                    ->update(['business_name' => 'PENAPICT']);
            }
        }

        if (Schema::hasTable('invoices')) {
            if (Schema::hasColumn('invoices', 'vendor_name')) {
                DB::table('invoices')
                    ->whereRaw("LOWER(COALESCE(vendor_name, '')) LIKE '%fariz hidayat%'")
                    ->update(['vendor_name' => 'PENAPICT']);
            }
            if (Schema::hasColumn('invoices', 'vendor_address')) {
                DB::table('invoices')
                    ->whereRaw("LOWER(COALESCE(vendor_address, '')) LIKE '%kombas purwokerto%'")
                    ->update(['vendor_address' => '']);
            }
        }
    }

    public function down(): void
    {
        // One-way cleanup of legacy test vendor strings
    }
};
