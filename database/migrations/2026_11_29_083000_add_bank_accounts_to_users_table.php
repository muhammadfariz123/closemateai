<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Rekening Utama (jika belum ada)
            if (!Schema::hasColumn('users', 'bank_name')) {
                $table->string('bank_name')->nullable()->default('BNI');
            }
            if (!Schema::hasColumn('users', 'bank_account_number')) {
                $table->string('bank_account_number')->nullable()->default('0431063867');
            }
            if (!Schema::hasColumn('users', 'bank_account_name')) {
                $table->string('bank_account_name')->nullable()->default('Umi Salamah');
            }

            // Rekening Kedua (misalnya BRI / Mandiri / BCA dll)
            if (!Schema::hasColumn('users', 'bank_name_2')) {
                $table->string('bank_name_2')->nullable()->default('BRI');
            }
            if (!Schema::hasColumn('users', 'bank_account_number_2')) {
                $table->string('bank_account_number_2')->nullable()->default('003201028500532');
            }
            if (!Schema::hasColumn('users', 'bank_account_name_2')) {
                $table->string('bank_account_name_2')->nullable()->default('Umi Salamah');
            }

            // Optional JSON accounts for multiple banks
            if (!Schema::hasColumn('users', 'bank_accounts_json')) {
                $table->json('bank_accounts_json')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $cols = ['bank_name_2', 'bank_account_number_2', 'bank_account_name_2', 'bank_accounts_json'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
