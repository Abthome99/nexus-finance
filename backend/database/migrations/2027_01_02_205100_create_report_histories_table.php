<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des rapports générés (§6) — traçabilité : qui a généré quel rapport, sur quelle
 * période, avec quels filtres, dans quel format. Le payload est persisté en JSON (filters +
 * options d'export) pour permettre re-consultation et re-téléchargement sans recalcul inventé.
 * Isolation foyer systématique (household_id + index). Aucune donnée financière y est dupliquée
 * de façon redondante : on stocke les PARAMÈTRES du rapport, pas les montants (recalcul à la volée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');                       // ex. « Bilan mensuel — janvier 2027 »
            $table->string('kind', 30);                    // monthly | yearly | category | income | accounts
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->string('format', 10)->nullable();      // csv | xlsx | pdf | null (aperçu seul)
            $table->json('filters');                       // compte / catégories / types / comparaison
            $table->timestamps();
            $table->softDeletes();

            $table->index(['household_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_histories');
    }
};