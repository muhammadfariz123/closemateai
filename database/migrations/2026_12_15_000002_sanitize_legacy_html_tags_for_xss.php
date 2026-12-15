<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $targets = [
            'bookings' => ['client_name', 'client_address', 'package_name', 'groom_name', 'bride_name', 'instagram', 'notes'],
            'client_reviews' => ['client_name', 'field_crew_names', 'review_comment'],
            'leads' => ['name', 'package_interest', 'notes', 'source'],
            'chats' => ['client_name', 'handled_by', 'quick_notes'],
            'quotations' => ['client', 'venue', 'internal_notes'],
            'invoices' => ['client_name', 'client_address', 'package_name', 'vendor_name'],
        ];

        foreach ($targets as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $existingCols = array_values(array_filter($columns, fn($col) => Schema::hasColumn($table, $col)));
            if (empty($existingCols)) {
                continue;
            }

            DB::table($table)->orderBy('id')->chunk(200, function ($rows) use ($table, $existingCols) {
                foreach ($rows as $row) {
                    $updates = [];
                    foreach ($existingCols as $col) {
                        $val = $row->{$col};
                        if (is_string($val) && $val !== '' && str_contains($val, '<')) {
                            $clean = strip_tags($val);
                            if ($clean !== $val) {
                                $updates[$col] = $clean;
                            }
                        }
                    }
                    if (!empty($updates)) {
                        DB::table($table)->where('id', $row->id)->update($updates);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // One-way data sanitization
    }
};
