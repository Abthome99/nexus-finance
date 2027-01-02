<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * §4A volet 7 : « acomptes » — marqueur du stade de règlement d'une transaction
     * (acompte = versement partiel, solde = règlement final). Valeurs contrôlées à l'application
     * (Transaction::PAYMENT_STAGES) ; colonne nullable : toute transaction existante remain valide.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->string('payment_stage', 10)->nullable(); // acompte|solde
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropColumn('payment_stage');
        });
    }
};