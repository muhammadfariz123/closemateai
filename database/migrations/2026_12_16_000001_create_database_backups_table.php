<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('database_backups')) {
            Schema::create('database_backups', function (Blueprint $table) {
                $table->id();
                $table->string('filename')->unique();
                $table->string('driver', 32)->nullable();
                $table->unsignedBigInteger('size_bytes')->default(0);
                $table->json('summary')->nullable();
                $table->longText('payload_base64');
                $table->boolean('is_automatic')->default(true);
                $table->string('created_by', 120)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backups');
    }
};
