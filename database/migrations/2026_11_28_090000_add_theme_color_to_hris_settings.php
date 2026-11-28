<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hris_settings') && !Schema::hasColumn('hris_settings', 'theme_color')) {
            Schema::table('hris_settings', function (Blueprint $table) {
                $table->string('theme_color', 20)->default('#4472c4')->after('late_penalty_per_hour');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hris_settings') && Schema::hasColumn('hris_settings', 'theme_color')) {
            Schema::table('hris_settings', function (Blueprint $table) {
                $table->dropColumn('theme_color');
            });
        }
    }
};
