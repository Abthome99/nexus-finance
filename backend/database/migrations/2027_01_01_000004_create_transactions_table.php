<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Transactions (Module 5) — chaque transaction génère une écriture équilibrée via le moteur comptable. */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('account_id')->constrained()->cascadeOnDelete(); // compte bancaire/espèces touché
            $t->foreignUuid('account_id_to')->nullable(); // virements : compte de destination
            $t->string('type', 20); // revenu|depense|virement|remboursement
            $t->decimal('amount', 18, 4); // toujours positif ; le signe vient du type
            $t->date('entry_date');
            $t->string('description', 500)->nullable();
            $t->string('category', 100)->nullable();
            $t->string('source', 30)->default('manual'); // manual|csv_import|pdf_import|mark_paid...
            $t->uuid('journal_line_id')->nullable(); // traçabilité : ligne comptable générée
            $t->timestamps();

            $t->index(['household_id', 'entry_date']);
            $t->index('account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};