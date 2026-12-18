<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Module 10 — PATRIMOINE :
 * - assets : actifs valorisés (immobilier, véhicules, épargne, comptes…)
 * - liabilities : passifs avec taux/durée (crédits, dettes diverses)
 * - asset_valuations : historique daté des valorisations → évolution patrimoniale honnête.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Les tables scaffold 0006 ('assets'/'liabilities') sont vides et inutilisées :
        // on les remplace par le schéma du Module 10. Si des données s'y trouvent
        // un jour, la migration refuse de les écraser (sécurité explicite).
        foreach (['assets', 'liabilities'] as $legacy) {
            if (Schema::hasTable($legacy)) {
                if ((int) DB::table($legacy)->count() > 0) {
                    throw new \RuntimeException("La table {$legacy} contient des données — intervention manuelle requise.");
                }
                Schema::dropIfExists($legacy);
            }
        }

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('type', 30)->default('autre'); // immobilier|vehicule|epargne|compte|investissement|objet_valeur|autre
            $table->date('acquisition_date')->nullable();
            $table->decimal('current_value', 18, 4)->default(0);
            $table->string('currency', 3)->default('EUR');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['household_id', 'type'], 'assets_hh_type_idx');
        });

        Schema::create('liabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('type', 30)->default('dette_diverse'); // pret_immobilier|credit_auto|credit_conso|dette_diverse
            $table->decimal('principal_amount', 18, 4)->default(0);
            $table->decimal('interest_rate', 6, 3)->nullable();     // % annuel nominal
            $table->unsignedInteger('duration_months')->nullable();
            $table->decimal('remaining_balance', 18, 4)->nullable(); // surcharge manuelle si connue
            $table->date('start_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['household_id', 'type'], 'liabilities_hh_type_idx');
        });

        Schema::create('asset_valuations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->date('valued_at');
            $table->decimal('value', 18, 4);
            $table->string('source', 20)->default('manuelle'); // manuelle|estimation
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['asset_id', 'valued_at'], 'valuations_unique_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_valuations');
        Schema::dropIfExists('liabilities');
        Schema::dropIfExists('assets');
    }
};