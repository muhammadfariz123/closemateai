<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'sim_client_name')) {
                    $table->string('sim_client_name', 120)->nullable()->default('Kak Dinda')->after('ai_persona_name');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'sim_client_name')) {
                    $table->dropColumn('sim_client_name');
                }
            });
        }
    }
};
