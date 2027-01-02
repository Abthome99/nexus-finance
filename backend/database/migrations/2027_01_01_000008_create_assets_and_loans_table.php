<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Patrimoine : actifs + crédits/emprunts (Modules 10-11). Montants décimaux. */
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->string('category', 50)->default('autre'); // immobilier|vehicule|epargne|investissement|objets|autre
            $t->decimal('value', 18, 4);
            $t->date('valuation_date')->nullable();
            $t->string('source', 20)->default('manual'); // manual|imported|estimated — distinction honnête
            $t->text('notes')->nullable();
            $t->timestamps();

            $t->index(['household_id', 'category']);
        });

        Schema::create('loans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->string('type', 30)->default('autre'); // pret_immobilier|credit_auto|credit_conso|autre
            $t->decimal('capital_initial', 18, 4);
            $t->decimal('interest_rate', 9, 6)->default(0); // taux annuel en % (décimal)
            $t->unsignedInteger('duration_months');
            $t->decimal('insurance_monthly', 18, 4)->default(0);
            $t->date('start_date');
            $t->unsignedTinyInteger('due_day')->nullable(); // jour de prélèvement 1-31
            $t->string('status', 20)->default('active'); // active|closed — défaut explicite (leçon projet)
            $t->timestamps();

            $t->index(['household_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
        Schema::dropIfExists('assets');
    }
};