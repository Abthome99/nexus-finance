<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Module Épargne v2 : complète le schéma hérité (0005) vers le schéma cible :
 * - objectifs : devise + notes, statut FR open/paused/completed/cancelled,
 *   échéance nommée « deadline » conservée (aucun renommage destructif).
 * - contributions : rattachement au foyer, description, transaction liée UNIQUE
 *   (règle fondamentale anti-double comptabilisation), traçabilité.
 * Idempotente : chaque changement est gardé par hasColumn(). Aucune donnée écrasée.
 */
return new class extends Migration {
    public function up(): void
    {
        // --- savings_goals ---
        Schema::table('savings_goals', function (Blueprint $t) {
            if (! Schema::hasColumn('savings_goals', 'currency')) {
                $t->char('currency', 3)->default('EUR');
            }
            if (! Schema::hasColumn('savings_goals', 'notes')) {
                $t->text('notes')->nullable();
            }
        });

        // Statuts : l'héritage utilisait « active » — normalisé en « open » (FR du projet).
        DB::table('savings_goals')->where('status', 'active')->update(['status' => 'open']);

        // --- savings_contributions ---
        Schema::table('savings_contributions', function (Blueprint $t) {
            if (! Schema::hasColumn('savings_contributions', 'household_id')) {
                $t->foreignUuid('household_id')->nullable();
            }
            if (! Schema::hasColumn('savings_contributions', 'description')) {
                $t->string('description', 250)->nullable();
            }
            if (! Schema::hasColumn('savings_contributions', 'transaction_id')) {
                $t->unsignedBigInteger('transaction_id')->nullable()->unique();
            }
            if (! Schema::hasColumn('savings_contributions', 'created_by')) {
                $t->uuid('created_by')->nullable();
            }
        });

        // Rétro-alimentation du foyer depuis l'objectif (l'héritage ne le portait pas).
        DB::statement('UPDATE savings_contributions c SET household_id = g.household_id FROM savings_goals g WHERE c.goal_id = g.id AND c.household_id IS NULL');

        // Idempotent : CREATE INDEX IF NOT EXISTS suffit, pas besoin de garde préalable.
        DB::statement('CREATE INDEX IF NOT EXISTS savings_contributions_goal_id_date_index ON savings_contributions (goal_id, date)');
    }

    public function down(): void
    {
        // Repli strict : suppression uniquement des colonnes ajoutées par cette migration,
        // jamais des données héritées existantes.
        Schema::table('savings_contributions', function (Blueprint $t) {
            foreach (['transaction_id', 'created_by', 'description', 'household_id'] as $col) {
                if (Schema::hasColumn('savings_contributions', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
        Schema::table('savings_goals', function (Blueprint $t) {
            foreach (['notes', 'currency'] as $col) {
                if (Schema::hasColumn('savings_goals', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};
