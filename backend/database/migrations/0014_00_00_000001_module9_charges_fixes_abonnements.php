<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 9 — « Charges fixes & Abonnements » : structure additive.
 *
 * - subscriptions.kind : distinguent les charges fixes des abonnements
 *   (colonne ajoutée avec défaut → données existantes préservées).
 * - payment_logs : historique réel des paiements (date, montant, compte,
 *   note) — alimente « Historique des paiements » et « Statistiques ».
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->string('kind', 20)->default('subscription')->after('frequency');
        });

        DB::statement(
            "ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_kind_check "
            . "CHECK (kind IN ('charge','subscription'))"
        );

        Schema::create('payment_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $t->uuid('household_id');
            $t->date('paid_at');
            $t->decimal('amount', 18, 4);
            $t->uuid('account_id')->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamps();

            $t->index(['household_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_kind_check');
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->dropColumn('kind');
        });
        Schema::dropIfExists('payment_logs');
    }
};