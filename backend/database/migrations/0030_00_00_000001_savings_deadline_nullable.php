<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le schéma hérité (0005) déclarait « deadline » NOT NULL ; dans le module Épargne
 * v2 l'échéance cible est FACULTATIVE. Correction par SQL natif (déterministe,
 * aucune dépendance doctrine).
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('savings_goals', 'deadline')) { return; }
        DB::statement('ALTER TABLE savings_goals ALTER COLUMN deadline DROP NOT NULL');
    }

    public function down(): void
    {
        // Repli : on ne ré-impose NOT NULL que si aucune valeur nulle n'existe.
        $nulls = (int) \Illuminate\Support\Facades\DB::table('savings_goals')->whereNull('deadline')->count();
        if ($nulls === 0 && Schema::hasColumn('savings_goals', 'deadline')) {
            DB::statement('ALTER TABLE savings_goals ALTER COLUMN deadline SET NOT NULL');
        }
    }
};
