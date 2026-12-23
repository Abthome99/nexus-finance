<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Imports bancaires PDF (addendum §21 du prompt maître, 20/12/2026) :
 * - bank_import_files : un relevé déposé (fichier stocké en privé, compte cible unique en v1).
 * - bank_import_items : chaque ligne détectée passe par une FILE DE VALIDATION HUMAINE
 *   (règle §21-4 : jamais d'insertion silencieuse), avec détection de doublons et
 *   traçabilité vers la transaction créée.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('bank_import_files')) {
            throw new \RuntimeException('La table bank_import_files existe déjà — intervention manuelle requise, aucune donnée écrasée.');
        }

        Schema::create('bank_import_files', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('filename', 255);
            $t->string('source_type', 16)->default('pdf'); // pdf|ofx|qif — v1 : pdf
            $t->foreignUuid('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->string('status', 16)->default('pending'); // pending|processed|rejected|failed
            $t->integer('items_total')->default(0);
            $t->integer('items_accepted')->default(0);
            $t->integer('items_rejected')->default(0);
            $t->text('error_message')->nullable();
            $t->timestamps();
            $t->index(['household_id', 'created_at']);
        });

        Schema::create('bank_import_items', function (Blueprint $t) {
            $t->id();
            // bigint : aligné sur bank_import_files.id ($t->id()) — foreignUuid causait
            // une incompatibilité de types SQLSTATE 42804 détectée en migration.
            $t->foreignId('import_file_id')->constrained('bank_import_files')->cascadeOnDelete();
            $t->integer('row_index');
            $t->text('raw_line');
            $t->date('parsed_date')->nullable();
            $t->text('description')->nullable();
            $t->decimal('amount', 18, 4)->nullable(); // signé (négatif = dépense)
            $t->decimal('balance', 18, 4)->nullable();
            $t->string('dedupe_key', 64);
            $t->boolean('is_duplicate')->default(false);
            $t->foreignUuid('suggested_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->string('decision', 16)->default('pending'); // pending|accepted|rejected
            $t->unsignedBigInteger('transaction_id')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['import_file_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_import_items');
        Schema::dropIfExists('bank_import_files');
    }
};