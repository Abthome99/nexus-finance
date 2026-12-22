<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatisations v1 : complète le schéma hérité (0008) sans jamais l'écraser.
 * - automation_runs.household_id (isolation foyer à la requête + index)
 * - automation_rules.cooldown_minutes (anti-spam configurable)
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('automation_runs', 'household_id')) {
            Schema::table('automation_runs', function (Blueprint $t) {
                $t->foreignUuid('household_id')->nullable();
            });
            // Rétro-alimentation depuis la règle liée.
            DB::statement('UPDATE automation_runs r SET household_id = ru.household_id FROM automation_rules ru WHERE r.rule_id = ru.id');
        }
        if (! Schema::hasColumn('automation_rules', 'cooldown_minutes')) {
            Schema::table('automation_rules', function (Blueprint $t) {
                $t->integer('cooldown_minutes')->default(60);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('automation_runs', 'household_id')) {
            Schema::table('automation_runs', function (Blueprint $t) { $t->dropColumn('household_id'); });
        }
        if (Schema::hasColumn('automation_rules', 'cooldown_minutes')) {
            Schema::table('automation_rules', function (Blueprint $t) { $t->dropColumn('cooldown_minutes'); });
        }
    }
};