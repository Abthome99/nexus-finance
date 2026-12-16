<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Correctif du module « Charges fixes & abonnements ».
 *
 * La migration 0005 a créé `frequency` via Blueprint->enum(), ce qui génère en
 * PostgreSQL un varchar + une contrainte CHECK nommée subscriptions_frequency_check
 * (valeurs : daily, weekly, monthly, yearly). La migration 0012 a élargi le TYPE
 * de la colonne en varchar(20) mais n'a pas touché cette CHECK — d'où le rejet
 * de 'quarterly' / 'semi_annual' par la base (SQLSTATE 23514).
 *
 * On remplace donc la contrainte par une version qui autorise les six fréquences
 * du module (les deux legacy daily/weekly restent valides) : intégrité préservée
 * au niveau DB, réversible si aucune nouvelle fréquence n'a été utilisée.
 */
return new class extends Migration {
    private const ALL_FREQUENCIES = ['daily', 'weekly', 'monthly', 'quarterly', 'semi_annual', 'yearly'];

    public function up(): void
    {
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_frequency_check');

        $list = "'" . implode("','", self::ALL_FREQUENCIES) . "'";
        DB::statement(
            'ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_frequency_check '
            . "CHECK (frequency IN ($list))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_frequency_check');

        // Restauration stricte uniquement si aucune ligne ne porte les nouvelles fréquences.
        $hasNewValues = DB::table('subscriptions')
            ->whereIn('frequency', ['quarterly', 'semi_annual'])->exists();

        if (! $hasNewValues) {
            DB::statement(
                "ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_frequency_check "
                . "CHECK (frequency IN ('daily','weekly','monthly','yearly'))"
            );
        }
    }
};