<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('chats') && !Schema::hasColumn('chats', 'source_quotation_id')) {
            Schema::table('chats', function (Blueprint $table) {
                $table->string('source_quotation_id', 64)->nullable()->index();
            });
        }

        if (Schema::hasTable('quotations') && !Schema::hasColumn('quotations', 'lead_id')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->unsignedBigInteger('lead_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('chats') && Schema::hasColumn('chats', 'source_quotation_id')) {
            Schema::table('chats', function (Blueprint $table) {
                $table->dropColumn('source_quotation_id');
            });
        }

        if (Schema::hasTable('quotations') && Schema::hasColumn('quotations', 'lead_id')) {
            Schema::table('quotations', function (Blueprint $table) {
                $table->dropColumn('lead_id');
            });
        }
    }
};
