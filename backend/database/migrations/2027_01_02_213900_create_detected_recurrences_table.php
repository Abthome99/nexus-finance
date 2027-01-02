<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Récurrences DÉTECTÉES (§4) — opérations répétitives identifiées automatiquement depuis
 * l'historique réel (transactions + échéances d'abonnements), soumises à confirmation humaine.
 *
 * Règle absolue : une récurrence détectée N'est JAMAIS transformée en opération bancaire réelle
 * automatiquement — elle reste une ESTIMATION tant que l'utilisateur ne la confirme pas. La
 * confirmation se fait ici (statut), jamais par création de transaction déclenchée à distance.
 * Isolation foyer systématique (household_id). Signature = déduplication anti-double-comptage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detected_recurrences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // qui a confirmé/ignoré

            $table->string('signature', 120);   // dédup : catégorie+montant+intervalle (anti-double)
            $table->string('kind', 20);         // revenu | depense | abonnement | credit | paiement
            $table->string('category', 100)->nullable();
            $table->string('description')->nullable(); // libellé type détecté
            $table->decimal('amount', 18, 4);
            $table->string('frequency', 20)->default('monthly'); // monthly | quarterly | yearly | weekly | irregular
            $table->integer('interval_days')->nullable();        // espacement moyen détecté (jours)
            $table->foreignUuid('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('detected');   // detected | imported | manual

            $table->string('status', 20)->default('detected');   // detected | confirmed | ignored
            $table->date('next_expected_date')->nullable();      // prochaine occurrence estimée
            $table->integer('occurrences_count')->default(0);    // nb d'opérations corrélatées trouvées
            $table->decimal('confidence', 5, 2)->nullable();     // fiabilité 0–100 (§9) — jamais inventé
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['household_id', 'signature']);       // anti-double détection par foyer
            $table->index(['household_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detected_recurrences');
    }
};