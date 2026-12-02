<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('booking_id')->nullable()->index();
                $table->string('invoice_id')->nullable()->index();
                $table->decimal('amount', 15, 2)->default(0);
                $table->date('payment_date')->nullable();
                $table->string('method')->nullable()->default('Transfer Bank');
                $table->string('note')->nullable();
                $table->string('recorded_by')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('financial_expenses')) {
            Schema::table('financial_expenses', function (Blueprint $table) {
                if (!Schema::hasColumn('financial_expenses', 'category')) {
                    $table->string('category')->default('Operasional');
                }
                if (!Schema::hasColumn('financial_expenses', 'is_sample')) {
                    $table->boolean('is_sample')->default(false);
                }
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table) {
                if (!Schema::hasColumn('bookings', 'dp_required')) {
                    $table->decimal('dp_required', 15, 2)->default(0);
                }
                if (!Schema::hasColumn('bookings', 'lead_id')) {
                    $table->unsignedBigInteger('lead_id')->nullable()->index();
                }
                if (!Schema::hasColumn('bookings', 'public_progress_token')) {
                    $table->string('public_progress_token')->nullable()->index();
                }
                if (!Schema::hasColumn('bookings', 'public_review_token')) {
                    $table->string('public_review_token')->nullable()->index();
                }
                if (!Schema::hasColumn('bookings', 'is_sample')) {
                    $table->boolean('is_sample')->default(false);
                }
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'public_token')) {
                    $table->string('public_token')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('quotations')) {
            Schema::table('quotations', function (Blueprint $table) {
                if (!Schema::hasColumn('quotations', 'booking_id')) {
                    $table->unsignedBigInteger('booking_id')->nullable()->index();
                }
                if (!Schema::hasColumn('quotations', 'approved_at')) {
                    $table->timestamp('approved_at')->nullable();
                }
                if (!Schema::hasColumn('quotations', 'approved_by_name')) {
                    $table->string('approved_by_name')->nullable();
                }
                if (!Schema::hasColumn('quotations', 'approved_ip')) {
                    $table->string('approved_ip')->nullable();
                }
                if (!Schema::hasColumn('quotations', 'public_token')) {
                    $table->string('public_token')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('system_activities')) {
            Schema::table('system_activities', function (Blueprint $table) {
                if (!Schema::hasColumn('system_activities', 'subject_type')) {
                    $table->string('subject_type')->nullable();
                }
                if (!Schema::hasColumn('system_activities', 'subject_id')) {
                    $table->string('subject_id')->nullable();
                }
                if (!Schema::hasColumn('system_activities', 'is_deleted_subject')) {
                    $table->boolean('is_deleted_subject')->default(false);
                }
            });
        }

        if (Schema::hasTable('hris_attendances')) {
            Schema::table('hris_attendances', function (Blueprint $table) {
                if (!Schema::hasColumn('hris_attendances', 'accuracy')) {
                    $table->float('accuracy')->nullable();
                }
                if (!Schema::hasColumn('hris_attendances', 'location_status')) {
                    $table->string('location_status')->default('inside_radius');
                }
            });
        }

        foreach (['hris_employees', 'office_work_evaluations', 'client_reviews'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                    if (!Schema::hasColumn($tbl, 'is_sample')) {
                        $table->boolean('is_sample')->default(false);
                    }
                });
            }
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'pelunasan_days')) {
                    $table->integer('pelunasan_days')->default(7);
                }
                if (!Schema::hasColumn('users', 'reschedule_max')) {
                    $table->integer('reschedule_max')->default(1);
                }
                if (!Schema::hasColumn('users', 'reschedule_days')) {
                    $table->integer('reschedule_days')->default(60);
                }
                if (!Schema::hasColumn('users', 'transport_rule')) {
                    $table->text('transport_rule')->nullable();
                }
                if (!Schema::hasColumn('users', 'ai_persona_name')) {
                    $table->string('ai_persona_name')->nullable();
                }
                if (!Schema::hasColumn('users', 'two_factor_enabled')) {
                    $table->boolean('two_factor_enabled')->default(false);
                }
                if (!Schema::hasColumn('users', 'two_factor_code')) {
                    $table->string('two_factor_code')->nullable();
                }
                if (!Schema::hasColumn('users', 'two_factor_expires_at')) {
                    $table->timestamp('two_factor_expires_at')->nullable();
                }
                if (!Schema::hasColumn('users', 'password_reset_token')) {
                    $table->string('password_reset_token')->nullable();
                }
                if (!Schema::hasColumn('users', 'password_reset_expires_at')) {
                    $table->timestamp('password_reset_expires_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
