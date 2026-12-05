<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('studio_operational_settings') && !Schema::hasColumn('studio_operational_settings', 'hpp_templates')) {
            Schema::table('studio_operational_settings', function (Blueprint $table) {
                $table->json('hpp_templates')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('studio_operational_settings') && Schema::hasColumn('studio_operational_settings', 'hpp_templates')) {
            Schema::table('studio_operational_settings', function (Blueprint $table) {
                $table->dropColumn('hpp_templates');
            });
        }
    }
};
