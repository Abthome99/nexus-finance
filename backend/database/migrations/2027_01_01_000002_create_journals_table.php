<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Moteur comptable partie double : journaux + lignes (débits/crédits équilibrés). */
    public function up(): void
    {
        Schema::create('journals', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->date('entry_date');
            $t->text('description')->nullable();
            $t->string('source', 50)->nullable(); // manual | import | reconciliation...
            $t->timestamps();

            $t->index(['household_id', 'entry_date']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('journal_id')->constrained()->cascadeOnDelete();
            $t->string('account_code', 64);
            $t->decimal('debit', 18, 4)->default(0); // jamais de flottant : décimal PostgreSQL
            $t->decimal('credit', 18, 4)->default(0);
            $t->string('label', 255)->nullable();
            $t->timestamps();

            $t->index('account_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
    }
};