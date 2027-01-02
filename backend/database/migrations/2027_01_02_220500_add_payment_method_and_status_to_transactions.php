<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colonnes complémentaires de la rubrique « Transactions » (§1) : moyen de paiement + statut.
 *
 * - `payment_method` : informatif (carte / espèces / virement / chèque / prélèvement) — ne modifie
 *   PAS la comptabilisation (les soldes restent pilotés par le type + les écritures, §10 cohérence).
 * - `status` : métadonnée de workflow (§4 « valider plusieurs opérations ») — purement informative ;
 *   aucune incidence sur revenus/dépenses/soldes/dashboard/rapports/prévisions (cohérence §10 préservée).
 * L'origine (manuelle vs import) est déjà portée par la colonne existante `source` (§1) : pas de doublon.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('payment_method', 30)->nullable()->after('category');
            $table->string('status', 20)->default('validee')->after('payment_method'); // validee | a_valider
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'status']);
        });
    }
};