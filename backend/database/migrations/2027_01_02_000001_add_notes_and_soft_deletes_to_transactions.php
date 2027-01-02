<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transactions — « gestion complète des modifications et suppressions » :
     * - colonne `notes` (texte libre, éditor avec la description) ;
     * - soft delete (`deleted_at`) : suppression avec restauration possible (protection contre
     *   les erreurs de manipulation), l'écriture comptable étant purgeée à la suppression pour
     *   que soldes/statistiques se recalculent toujours sans double comptabilisation.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            if (! Schema::hasColumn('transactions', 'notes')) {
                $t->text('notes')->nullable();
            }
            if (! Schema::hasColumn('transactions', 'deleted_at')) {
                $t->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            if (Schema::hasColumn('transactions', 'deleted_at')) {
                $t->dropSoftDeletes();
            }
            if (Schema::hasColumn('transactions', 'notes')) {
                $t->dropColumn('notes');
            }
        });
    }
};
