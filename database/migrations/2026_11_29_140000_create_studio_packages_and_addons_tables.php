<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('studio_packages')) {
            Schema::create('studio_packages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('name');
                $table->string('category')->default('Wedding');
                $table->decimal('price', 14, 2)->default(0);
                $table->decimal('cost_cetak', 14, 2)->default(0);
                $table->decimal('cost_bingkai', 14, 2)->default(0);
                $table->decimal('cost_album', 14, 2)->default(0);
                $table->decimal('cost_kru', 14, 2)->default(0);
                $table->decimal('cost_lainnya', 14, 2)->default(0);
                $table->decimal('hpp_total', 14, 2)->default(0);
                $table->text('description')->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('studio_addons')) {
            Schema::create('studio_addons', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('name');
                $table->string('category')->default('Cetak & Bingkai');
                $table->decimal('price', 14, 2)->default(0);
                $table->decimal('hpp_amount', 14, 2)->default(0);
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_addons');
        Schema::dropIfExists('studio_packages');
    }
};
