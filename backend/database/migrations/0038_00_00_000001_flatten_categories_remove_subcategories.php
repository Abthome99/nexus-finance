<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aplatissement des catégories sur demande explicite de l'utilisateur (25/12/2026) :
 * « Supprimer toute notion de sous-catégorie. Conserver chaque catégorie de manière
 * indépendante. » — aucune catégorie n'est supprimée ni renommée ; seul le lien
 * hiérarchique parent_id est effacé, toutes les catégories existantes sont préservées.
 *
 * down() est volontairement un no-op documenté : la hiérarchie d'origine n'est pas
 * recoverable après coup (elle a été retirée à la demande de l'utilisateur).
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('categories', 'parent_id')) {
            return; // colonne déjà absente : rien à faire, jamais d'écrasement silencieux
        }

        $removed = DB::table('categories')->whereNotNull('parent_id')->update(['parent_id' => null]);
        \Illuminate\Support\Facades\Log::info('Catégories aplatis : ' . $removed . ' lien(s) hiérarchique(s) effacé(s).');
    }

    public function down(): void
    {
        // No-op intentionnel : voir docblock. La suppression de la hiérarchie est une
        // demande utilisateur explicite et définitive ; rien à restaurer.
    }
};