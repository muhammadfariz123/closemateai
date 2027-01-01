<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (!Schema::hasColumn('bookings', 'business_unit')) {
                    $table->string('business_unit', 60)->default('Penapict')->after('user_id');
                }
                if (!Schema::hasColumn('bookings', 'addon_package')) {
                    $table->string('addon_package', 255)->nullable()->after('package_name');
                }
                if (!Schema::hasColumn('bookings', 'extras_amount')) {
                    $table->decimal('extras_amount', 15, 2)->default(0)->after('extras_detail');
                }
                if (!Schema::hasColumn('bookings', 'print_4r_item')) {
                    $table->string('print_4r_item', 160)->nullable()->after('cost_cetak_4r');
                }
                if (!Schema::hasColumn('bookings', 'print_jumbo_item')) {
                    $table->string('print_jumbo_item', 160)->nullable()->after('cost_cetak_jumbo');
                }
            });
        }

        if (Schema::hasTable('studio_packages')) {
            Schema::table('studio_packages', function (Blueprint $table) {
                if (!Schema::hasColumn('studio_packages', 'business_unit')) {
                    $table->string('business_unit', 60)->default('Penapict')->after('user_id');
                }
                if (!Schema::hasColumn('studio_packages', 'print_composition')) {
                    $table->json('print_composition')->nullable()->after('cost_lainnya');
                }
            });
        }

        if (!Schema::hasTable('crew_fee_tariffs')) {
            Schema::create('crew_fee_tariffs', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('business_unit', 60)->default('Penapict');
                $table->string('crew_name', 120);
                $table->string('role', 80)->default('Fotografer');
                $table->decimal('standard_fee', 15, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('booking_crew_assignments')) {
            Schema::create('booking_crew_assignments', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('booking_id')->index();
                $table->string('business_unit', 60)->default('Penapict');
                $table->string('crew_name', 120);
                $table->string('role', 80)->default('Fotografer');
                $table->decimal('standard_fee', 15, 2)->default(0);
                $table->decimal('custom_fee', 15, 2)->nullable();
                $table->decimal('effective_fee', 15, 2)->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('print_price_configs')) {
            Schema::create('print_price_configs', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('business_unit', 60)->default('Penapict');
                $table->string('period_month', 10)->default('default');
                $table->decimal('price_4r_sheet', 15, 2)->default(1200);
                $table->decimal('price_10r', 15, 2)->default(8500);
                $table->decimal('price_12r_cetak', 15, 2)->default(24000);
                $table->decimal('price_12r_frame', 15, 2)->default(48000);
                $table->decimal('price_16r_cetak', 15, 2)->default(50000);
                $table->decimal('price_16r_frame', 15, 2)->default(65000);
                $table->decimal('price_20r_cetak', 15, 2)->default(0);
                $table->decimal('price_20r_frame', 15, 2)->default(0);
                $table->decimal('price_wedding_book', 15, 2)->default(395000);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('monthly_settlements')) {
            Schema::create('monthly_settlements', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('business_unit', 60)->default('Penapict');
                $table->string('period_month', 10);
                $table->decimal('saldo_awal', 15, 2)->default(0);
                $table->decimal('saldo_cetak_frame', 15, 2)->default(0);
                $table->decimal('kasbon_owner', 15, 2)->default(0);
                $table->decimal('koreksi_cetak', 15, 2)->nullable();
                $table->decimal('koreksi_frame', 15, 2)->nullable();
                $table->decimal('album_magnetik_setoran', 15, 2)->nullable();
                $table->json('profit_share_rules')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_settlements');
        Schema::dropIfExists('print_price_configs');
        Schema::dropIfExists('booking_crew_assignments');
        Schema::dropIfExists('crew_fee_tariffs');
    }
};
