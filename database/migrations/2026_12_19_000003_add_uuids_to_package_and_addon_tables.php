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
        foreach (['studio_packages', 'studio_addons', 'invoice_packages'] as $tableName) {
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

            $rows = DB::table($tableName)->whereNull('uuid')->get(['id']);
            foreach ($rows as $row) {
                DB::table($tableName)->where('id', $row->id)->update(['uuid' => (string) Str::uuid()]);
            }
        }
    }

    public function down(): void
    {
        // Preserve public UUIDs on rollback
    }
};
