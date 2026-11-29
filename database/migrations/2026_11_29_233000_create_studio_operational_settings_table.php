<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('studio_operational_settings')) {
            Schema::create('studio_operational_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->integer('daily_quota_sessions')->default(5);
                $table->string('open_hour', 10)->default('08:00');
                $table->string('close_hour', 10)->default('21:00');
                $table->float('slot_duration_hours')->default(2.0);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_operational_settings');
    }
};
