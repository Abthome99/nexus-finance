<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Charges fixes & abonnements » — extension additive de la table
 * subscriptions (migration 0005) : aucune colonne existante n'est supprimée,
 * les données éventuelles sont préservées.
 *
 * - frequency : enum(daily,weekly,monthly,yearly) → varchar(20) pour autoriser
 *   quarterly (trimestriel) et semi_annual (semestriel) sans contrainte de type DB.
 * - category_id / account_id : liaisons vers les catégories et comptes du foyer.
 * - last_paid_at : traçabilité des paiements effectués.
 */
return new class extends Migration {
    public function up(): void
    {
        // 1. Élargir frequency (l'enum n'incluait ni trimestriel ni semestriel).
        DB::statement("ALTER TABLE subscriptions ALTER COLUMN frequency TYPE character varying(20)");

        // 2. Nouvelles colonnes.
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->uuid('category_id')->nullable()->after('merchant_id');
            $table->uuid('account_id')->nullable()->after('category_id');
            $table->text('notes')->nullable()->after('amount');
            $table->date('last_paid_at')->nullable()->after('next_due_date');

            $table->index(['household_id', 'status']);
            $table->index('next_due_date');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['household_id', 'status']);
            $table->dropIndex(['next_due_date']);
            $table->dropColumn(['category_id', 'account_id', 'notes', 'last_paid_at']);
        });

        // Restauration de la contrainte d'origine (Laravel génère varchar + CHECK,
        // pas un type enum natif en PostgreSQL) — uniquement si aucune ligne ne
        // contient les nouvelles fréquences, sinon on garde le charset élargi.
        $hasNewValues = DB::table('subscriptions')
            ->whereIn('frequency', ['quarterly', 'semi_annual'])->exists();

        if (! $hasNewValues) {
            DB::statement(
                "ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_frequency_check"
            );
            DB::statement(
                "ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_frequency_check "
                . "CHECK (frequency IN ('daily','weekly','monthly','yearly'))"
            );
        }
    }
};
