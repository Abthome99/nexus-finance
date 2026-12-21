<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Simulations (what-if) : on enregistre uniquement les PARAMÈTRES d'un scénario,
 * jamais des résultats pré-calculés — le calcul est toujours refait à la demande
 * par AmortizationService, ce qui garantit qu'aucun chiffre n'accepte.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('simulations')) {
            throw new \RuntimeException('La table simulations existe déjà — aucune donnée écrasée, intervention manuelle requise.');
        }

        Schema::create('simulations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->jsonb('params'); // montant, taux, durée, assurance, prépaiement éventuel…
            $t->text('notes')->nullable();
            $t->timestamps();

            $t->index(['household_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulations');
    }
};