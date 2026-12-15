<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        if (!Schema::hasColumn('users', 'public_calendar_token')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('public_calendar_token', 64)->nullable()->unique()->after('public_booking_token');
            });
        }

        // Backfill tokens for existing users
        DB::table('users')->whereNull('public_calendar_token')->orderBy('id')->chunk(100, function ($users) {
            foreach ($users as $user) {
                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['public_calendar_token' => Str::random(32)]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'public_calendar_token')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('public_calendar_token');
            });
        }
    }
};
