<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('invoices')) {
            return;
        }

        // Deduplicate any legacy colliding (user_id, invoice_number) rows before adding the unique constraint
        $duplicates = DB::table('invoices')
            ->select('user_id', 'invoice_number', DB::raw('COUNT(*) as cnt'))
            ->groupBy('user_id', 'invoice_number')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $rows = DB::table('invoices')
                ->where('user_id', $dup->user_id)
                ->where('invoice_number', $dup->invoice_number)
                ->orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $idx = 0;
            foreach ($rows as $row) {
                $idx++;
                if ($idx === 1) {
                    continue;
                }
                DB::table('invoices')
                    ->where('id', $row->id)
                    ->update(['invoice_number' => $row->invoice_number . '-DUP-' . $idx]);
            }
        }

        try {
            Schema::table('invoices', function (Blueprint $table) {
                $table->unique(['user_id', 'invoice_number'], 'invoices_user_number_unique');
            });
        } catch (\Throwable $e) {
            // Index already exists on some environments
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('invoices')) {
            return;
        }
        try {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropUnique('invoices_user_number_unique');
            });
        } catch (\Throwable $e) {
        }
    }
};
