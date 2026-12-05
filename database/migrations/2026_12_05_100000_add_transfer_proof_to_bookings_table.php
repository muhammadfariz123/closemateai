<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (!Schema::hasColumn('bookings', 'dp_proof_url')) {
                    $table->string('dp_proof_url')->nullable()->after('dp_required');
                }
                if (!Schema::hasColumn('bookings', 'dp_proof_uploaded_at')) {
                    $table->timestamp('dp_proof_uploaded_at')->nullable()->after('dp_proof_url');
                }
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (!Schema::hasColumn('payments', 'proof_url')) {
                    $table->string('proof_url')->nullable()->after('note');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (Schema::hasColumn('bookings', 'dp_proof_uploaded_at')) {
                    $table->dropColumn('dp_proof_uploaded_at');
                }
                if (Schema::hasColumn('bookings', 'dp_proof_url')) {
                    $table->dropColumn('dp_proof_url');
                }
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (Schema::hasColumn('payments', 'proof_url')) {
                    $table->dropColumn('proof_url');
                }
            });
        }
    }
};
