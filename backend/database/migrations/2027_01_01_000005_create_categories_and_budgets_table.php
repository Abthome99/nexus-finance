<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Catégories personnalisées (Module 6) + budgets mensuels (Module 7). */
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('type', 10)->default('depense'); // revenu|depense
            $t->string('color', 7)->default('#22d3ee');
            $t->string('icon', 30)->nullable();
            $t->foreignUuid('parent_id')->nullable();
            $t->timestamps();

            $t->unique(['household_id', 'name', 'type']);
        });

        Schema::create('budgets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 150);
            $t->decimal('amount', 18, 4); // budget prévu, décimal — jamais de flottant
            $t->date('period_start');
            $t->date('period_end');
            $t->timestamps();

            $t->index(['household_id', 'period_start', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('categories');
    }
};