<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * Lien prêt ↔ charge récurrente : chaque crédit actif génère/maintient une
 * « charge fixe » mensuelle (visible dans Charges fixes, échéances, alertes
 * et calendrier). La colonne est nullable — les anciens prêts s'y brancheront
 * lors de leur première édition ou à la commande nexus:loans:sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            if (! Schema::hasColumn('loans', 'subscription_id')) {
                $table->unsignedBigInteger('subscription_id')->nullable()->after('notes');
                $table->index('subscription_id', 'loans_subscription_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            if (Schema::hasColumn('loans', 'subscription_id')) {
                $table->dropIndex('loans_subscription_idx');
                $table->dropColumn('subscription_id');
            }
        });
    }
};