<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $testNames = ['test gold', 'data uji', 'uji coba'];

        if (Schema::hasTable('studio_packages')) {
            DB::table('studio_packages')
                ->where(function ($q) use ($testNames) {
                    foreach ($testNames as $name) {
                        $q->orWhereRaw("LOWER(name) LIKE ?", ["%{$name}%"]);
                    }
                })
                ->delete();
        }

        if (Schema::hasTable('invoice_packages')) {
            DB::table('invoice_packages')
                ->where(function ($q) use ($testNames) {
                    foreach ($testNames as $name) {
                        $q->orWhereRaw("LOWER(name) LIKE ?", ["%{$name}%"]);
                    }
                })
                ->delete();
        }

        if (Schema::hasTable('knowledge_files') && Schema::hasColumn('knowledge_files', 'extracted_text')) {
            DB::table('knowledge_files')->orderBy('id')->chunk(100, function ($files) {
                foreach ($files as $file) {
                    $text = (string) ($file->extracted_text ?? '');
                    if ($text === '' || !preg_match('/(test\s*gold|data\s*uji)/i', $text)) {
                        continue;
                    }
                    $lines = preg_split("/\r\n|\n|\r/", $text);
                    $filtered = array_filter($lines, fn ($line) => !preg_match('/(test\s*gold|data\s*uji)/i', $line));
                    DB::table('knowledge_files')
                        ->where('id', $file->id)
                        ->update(['extracted_text' => implode("\n", $filtered)]);
                }
            });
        }
    }

    public function down(): void
    {
        // One-way cleanup of test package records
    }
};
