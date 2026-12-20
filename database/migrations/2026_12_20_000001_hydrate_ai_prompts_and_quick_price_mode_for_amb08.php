<?php

use App\Models\User;
use App\Services\AiBrainService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        if (Schema::hasColumn('users', 'ai_require_data_before_price')) {
            $driver = DB::getDriverName();
            try {
                if ($driver === 'pgsql') {
                    DB::statement('ALTER TABLE users ALTER COLUMN ai_require_data_before_price SET DEFAULT false');
                } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                    DB::statement('ALTER TABLE users ALTER COLUMN ai_require_data_before_price SET DEFAULT 0');
                }
            } catch (\Throwable $e) {
            }
        }

        // Hydrate stored template prompts and switch unconfigured accounts to quick price mode (Modus Cepat)
        $users = User::all();
        foreach ($users as $u) {
            $dirty = false;
            $owner = $u->getEffectiveOwner() ?: $u;
            $type = $owner->ai_personality_type ?: 'casual';

            if (empty(trim((string) $u->ai_prompt)) || AiBrainService::hasTemplatePlaceholders($u->ai_prompt)) {
                $u->ai_prompt = AiBrainService::hydratePromptForStorage($u->ai_prompt, $owner, $type);
                $dirty = true;
            }

            if (Schema::hasColumn('users', 'ai_require_data_before_price')) {
                $reqData = is_array($u->ai_required_data) ? array_filter($u->ai_required_data) : [];
                $customQ = trim((string) ($u->ai_custom_questions ?? ''));
                if (($u->ai_require_data_before_price ?? false) && empty($reqData) && $customQ === '') {
                    $u->ai_require_data_before_price = false;
                    $dirty = true;
                }
            }

            if ($dirty) {
                $u->save();
            }
        }
    }

    public function down(): void
    {
        // Non-destructive data/default hygiene migration; nothing to revert.
    }
};
