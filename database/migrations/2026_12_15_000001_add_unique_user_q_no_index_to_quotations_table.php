<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (!Schema::hasTable('quotations')) {
            return;
        }

        // Deduplicate any legacy (user_id, q_no) collisions before applying unique index
        $duplicates = DB::table('quotations')
            ->select('user_id', 'q_no', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('user_id')
            ->groupBy('user_id', 'q_no')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $rows = DB::table('quotations')
                ->where('user_id', $dup->user_id)
                ->where('q_no', $dup->q_no)
                ->orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $first = true;
            $seq = 2;
            foreach ($rows as $row) {
                if ($first) {
                    $first = false;
                    continue;
                }
                DB::table('quotations')
                    ->where('id', $row->id)
                    ->update(['q_no' => $row->q_no . '-' . $seq++]);
            }
        }

        try {
            if (!Schema::hasIndex('quotations', 'quotations_user_id_q_no_unique')) {
                Schema::table('quotations', function (Blueprint $table) {
                    $table->unique(['user_id', 'q_no'], 'quotations_user_id_q_no_unique');
                });
            }
        } catch (\Throwable $e) {
            // Index already exists on some environments
        }
    }

    public function down(): void
    {
        try {
            if (Schema::hasTable('quotations') && Schema::hasIndex('quotations', 'quotations_user_id_q_no_unique')) {
                Schema::table('quotations', function (Blueprint $table) {
                    $table->dropUnique('quotations_user_id_q_no_unique');
                });
            }
        } catch (\Throwable $e) {
        }
    }
};
