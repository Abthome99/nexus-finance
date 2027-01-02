<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Imports bancaires (Module 15) : jobs + lignes avec validation humaine et anti-doublons. */
    public function up(): void
    {
        Schema::create('import_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('filename', 255)->nullable();
            $t->string('status', 20)->default('pending'); // pending|imported|rejected
            $t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('imported_rows')->default(0);
            $t->timestamps();

            $t->index(['household_id', 'status']);
        });

        Schema::create('import_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('import_job_id')->constrained()->cascadeOnDelete();
            $t->date('entry_date');
            $t->string('label', 500);
            $t->decimal('amount', 18, 4); // signé tel quel dans le relevé (négatif = dépense)
            $t->string('inferred_type', 10)->nullable(); // revenu|depense (déduit du signe)
            $t->string('status', 30)->default('pending'); // pending|imported|duplicate|rejected
            $t->uuid('transaction_id')->nullable(); // traçabilité : transaction créée
            $t->string('dedup_hash', 64)->nullable(); // date+montant+libellé normalisé
            $t->timestamps();

            $t->index(['import_job_id', 'status']);
            $t->index('dedup_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_items');
        Schema::dropIfExists('import_jobs');
    }
};