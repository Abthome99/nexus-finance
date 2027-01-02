<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rattachement projet ↔ transaction (volet 7 « dépenses rattachées » du §4A).
     * Colonne NULLABLE + nullOnDelete : supprimer un projet ne supprime JAMAIS ses transactions
     * (pas de double comptabilisation, règle 6) — le lien est simplement relâché.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->foreignUuid('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $t->index(['household_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropForeign(['project_id']);
            $t->dropIndex(['household_id', 'project_id']);
        });
    }
};
