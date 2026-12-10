<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_activities') && !Schema::hasColumn('system_activities', 'actor_role')) {
            Schema::table('system_activities', function (Blueprint $table) {
                $table->string('actor_role', 60)->nullable()->after('actor');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('system_activities') && Schema::hasColumn('system_activities', 'actor_role')) {
            Schema::table('system_activities', function (Blueprint $table) {
                $table->dropColumn('actor_role');
            });
        }
    }
};
