<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Comptes financiers (Module 4) — solde initial en décimal, jamais de flottant. */
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 255);
            $t->string('type', 30)->default('courant'); // courant|epargne|espece|carte|credit|investissement|placement|actif|passif
            $t->char('currency', 3)->default('EUR');
            $t->decimal('initial_balance', 18, 4)->default(0);
            $t->string('account_code', 64)->nullable(); // codeledger généré à la création
            $t->timestamps();

            $t->index(['household_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};