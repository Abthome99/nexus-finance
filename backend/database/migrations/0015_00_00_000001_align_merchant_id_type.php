<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alignement des types du lien charge ↔ fournisseur :
 * subscriptions.merchant_id était uuid alors que merchants.id est bigint.
 * Aucune donnée n'utilise encore ce lien (colonne vierge) → conversion sûre.
 * La contrainte FK ON DELETE SET NULL complète le garde applicatif
 * (MerchantsController refuse la suppression si des charges sont rattachées).
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE subscriptions ALTER COLUMN merchant_id TYPE bigint USING NULL');
        DB::statement('CREATE INDEX IF NOT EXISTS subscriptions_merchant_id_idx ON subscriptions (merchant_id)');
        DB::statement(
            'ALTER TABLE subscriptions ADD CONSTRAINT fk_subscriptions_merchant '
            . 'FOREIGN KEY (merchant_id) REFERENCES merchants(id) ON DELETE SET NULL'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS fk_subscriptions_merchant');
        DB::statement('DROP INDEX IF EXISTS subscriptions_merchant_id_idx');
        // Restauration best-effort : les éventuelles valeurs bigint sont perdues.
        DB::statement('ALTER TABLE subscriptions ALTER COLUMN merchant_id TYPE uuid USING NULL');
    }
};