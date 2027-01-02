<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * §4A volet 4 — budget projet étendu :
     * - project_budget_lines : prévisionnel PAR CATÉGORIE (décimal 18,4, jamais flottant),
     *   comparé au réel des transactions rattachées portant la même catégorie.
     * - project_financings : financements du projet (apport, prêt, subvention, vente, autre).
     * Isolation foyer systématique (règle 3) ; montants en décimaux (règle 2).
     */
    public function up(): void
    {
        Schema::create('project_budget_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $t->string('category', 100);
            $t->decimal('planned', 18, 4)->default(0);
            $t->timestamps();

            $t->unique(['project_id', 'category']);
            $t->index('household_id');
        });

        Schema::create('project_financings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20)->default('apport'); // apport|pret|subvention|vente|autre
            $t->string('label', 150);
            $t->decimal('amount', 18, 4);
            $t->date('funded_on')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();

            $t->index(['project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_financings');
        Schema::dropIfExists('project_budget_lines');
    }
};
