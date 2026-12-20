<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Journal de rapprochement bancaire automatique (crédits/charges ↔ transactions).
     * Conserve la preuve complète : niveau de confiance, score, différence de montant,
     * preuves retenues et statut du cycle (certain auto / probable confirmé / rejeté).
     */
    public function up(): void
    {
        if (!Schema::hasTable('reconciliation_logs')) {
            Schema::create('reconciliation_logs', function (Blueprint $t) {
                $t->id();
                $t->foreignUuid('household_id');
                $t->unsignedBigInteger('subscription_id');
                $t->unsignedBigInteger('occurrence_id');
                $t->unsignedBigInteger('transaction_id')->nullable();
                $t->string('level', 20);                       // certain | probable
                $t->decimal('score', 5, 2)->default(0);
                $t->decimal('amount_diff', 18, 4)->nullable();
                $t->json('evidence')->nullable();               // fenêtre, mots-clés, compte…
                $t->string('status', 20)->default('pending');   // auto_matched | pending | confirmed | rejected
                $t->timestamps();

                $t->index(['household_id', 'subscription_id']);
                $t->index(['occurrence_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_logs');
    }
};
