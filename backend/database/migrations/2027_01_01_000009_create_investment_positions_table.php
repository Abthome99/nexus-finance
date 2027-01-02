<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Investissements (Module 12) : positions de portefeuille, valorisation honnête (jamais de fausse cotation temps réel). */
    public function up(): void
    {
        Schema::create('investment_positions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('symbol', 30);
            $t->string('name', 150)->nullable();
            $t->string('kind', 20)->default('action'); // action|etf|obligation|fonds|autre
            $t->decimal('quantity', 18, 6);
            $t->decimal('acquisition_price', 18, 4); // prix unitaire d'acquisition (décimal)
            $t->date('acquisition_date')->nullable();
            $t->string('valuation_source', 20)->default('manual'); // manual|imported|estimated — distinction honnête
            $t->decimal('current_value_per_unit', 18, 4)->nullable(); // valorisation saisie/importée/estimée, JAMAIS temps réel
            $t->date('valuation_date')->nullable();
            $t->timestamps();

            $t->index(['household_id', 'symbol']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_positions');
    }
};