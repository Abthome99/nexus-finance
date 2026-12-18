<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Module 12 — INVESTISSEMENTS :
 * - investment_positions : portefeuille de positions (quantité, prix moyen d'acquisition,
 *   dernier cours connu + SA source obligatoire — jamais de valorisation masquée en temps réel)
 * - investment_valuations : historique daté des cours / valorisations
 * - investment_dividends : dividendes encaissés (source également tracée)
 */
return new class extends Migration
{
    public function up(): void
    {
        // Les tables scaffold 0007 ('investment_positions'/'investment_dividends') sont vides
        // et inutilisées : remplacées par le schéma du Module 12. Si des données s'y
        // trouvent un jour, la migration refuse de les écraser (sécurité explicite).
        foreach (['investment_positions', 'investment_dividends'] as $legacy) {
            if (Schema::hasTable($legacy)) {
                if ((int) DB::table($legacy)->count() > 0) {
                    throw new \RuntimeException("La table {$legacy} contient des données — intervention manuelle requise.");
                }
                Schema::dropIfExists($legacy);
            }
        }

        Schema::create('investment_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('kind', 30)->default('autre'); // action|etf|obligation|fonds|autre
            $table->string('ticker', 20)->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->decimal('quantity', 18, 6)->default(0);
            $table->decimal('acquisition_price', 18, 4)->default(0); // coût moyen unitaire
            $table->date('acquisition_date')->nullable();
            $table->decimal('current_price', 18, 4)->nullable();
            $table->string('current_price_source', 20)->default('manuelle'); // manuelle|estimation
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['household_id', 'kind'], 'inv_pos_hh_kind_idx');
        });

        Schema::create('investment_valuations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('position_id')->constrained('investment_positions')->cascadeOnDelete();
            $table->date('valued_at');
            $table->decimal('price_per_unit', 18, 4);
            $table->string('source', 20)->default('manuelle');
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['position_id', 'valued_at'], 'inv_val_unique_date');
        });

        Schema::create('investment_dividends', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('position_id')->constrained('investment_positions')->cascadeOnDelete();
            $table->date('paid_at');
            $table->decimal('amount_total', 18, 4);
            $table->string('source', 20)->default('manuelle');
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_dividends');
        Schema::dropIfExists('investment_valuations');
        Schema::dropIfExists('investment_positions');
    }
};