<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $tables = [
            'bookings',
            'stock_items',
            'stock_opnames',
            'stock_transactions',
            'hris_employees',
            'hris_leaves',
            'hris_overtimes',
            'hris_payrolls',
            'hris_announcements',
            'chats',
            'financial_expenses',
            'client_reviews',
            'office_work_evaluations',
            'faqs',
            'team_members',
        ];

        foreach ($tables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            if (!Schema::hasColumn($tableName, 'uuid')) {
                try {
                    Schema::table($tableName, function (Blueprint $table) {
                        $table->uuid('uuid')->nullable()->unique();
                    });
                } catch (\Throwable $e) {
                    if (!Schema::hasColumn($tableName, 'uuid')) {
                        Schema::table($tableName, function (Blueprint $table) {
                            $table->uuid('uuid')->nullable();
                        });
                    }
                }
            }

            // PostgreSQL uuid columns reject empty string comparisons (`uuid = ''`); query NULL only.
            $rows = DB::table($tableName)->whereNull('uuid')->get(['id']);
            foreach ($rows as $row) {
                DB::table($tableName)->where('id', $row->id)->update(['uuid' => (string) Str::uuid()]);
            }
        }

        // SEC-09: Ensure primary Owner account has 2FA enabled in existing environments
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'two_factor_enabled')) {
            DB::table('users')
                ->whereRaw('LOWER(email) = ?', ['penapict@gmail.com'])
                ->update(['two_factor_enabled' => true]);
        }
    }

    public function down(): void
    {
        // Keep UUID columns and Owner 2FA protection intact on rollback
    }
};
