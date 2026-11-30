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
            if (!Schema::hasColumn('users', 'logo_url')) {
                $table->longText('logo_url')->nullable();
            }
            if (!Schema::hasColumn('users', 'tagline')) {
                $table->string('tagline')->nullable()->default('Elevate Your Moment Beyond Special');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('users', 'logo_url')) {
                $columns[] = 'logo_url';
            }
            if (Schema::hasColumn('users', 'tagline')) {
                $columns[] = 'tagline';
            }
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
