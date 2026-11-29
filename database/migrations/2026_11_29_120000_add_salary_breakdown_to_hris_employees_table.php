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
        if (!Schema::hasColumn('hris_employees', 'meal_rate')) {
            Schema::table('hris_employees', function (Blueprint $table) {
                $table->decimal('meal_rate', 14, 2)->default(50000)->nullable();
            });
        }
        if (!Schema::hasColumn('hris_employees', 'overtime_rate')) {
            Schema::table('hris_employees', function (Blueprint $table) {
                $table->decimal('overtime_rate', 14, 2)->default(75000)->nullable();
            });
        }
        if (!Schema::hasColumn('hris_employees', 'bonus_rate')) {
            Schema::table('hris_employees', function (Blueprint $table) {
                $table->decimal('bonus_rate', 14, 2)->default(100000)->nullable();
            });
        }
        if (!Schema::hasColumn('hris_employees', 'bank_name')) {
            Schema::table('hris_employees', function (Blueprint $table) {
                $table->string('bank_name', 50)->nullable();
            });
        }
        if (!Schema::hasColumn('hris_employees', 'bank_account')) {
            Schema::table('hris_employees', function (Blueprint $table) {
                $table->string('bank_account', 50)->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('hris_employees', function (Blueprint $table) {
            if (Schema::hasColumn('hris_employees', 'bank_account')) {
                $table->dropColumn(['meal_rate', 'overtime_rate', 'bonus_rate', 'bank_name', 'bank_account']);
            }
        });
    }
};
