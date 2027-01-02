<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Module Projets (§4A du prompt projet) — fondation v1 :
     * - projects : CRUD + archivage (statut 'archive') + duplication + budget prévisionnel (décimal 18,4).
     * - project_tasks : tâches, sous-tâches (parent_task_id), jalons (is_milestone), responsables, échéances, priorités.
     * - project_task_comments : commentaires traçables des tâches (auteur + horodatage).
     * Isolation foyer systématique (règle 3) ; montants jamais en flottant (règle 2).
     */
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->text('description')->nullable();
            $t->string('status', 20)->default('planifie'); // planifie|en_cours|pause|termine|archive
            $t->string('priority', 10)->default('normale'); // faible|normale|haute|urgente
            $t->string('kind', 20)->default('personnel'); // personnel|familial|professionnel|immobilier|voyage|achat|epargne
            $t->string('category', 100)->nullable(); // catégorie personnalisée libre (volet 3)
            $t->json('tags')->nullable(); // tags libres, filtrables (volet 3)
            $t->string('color', 7)->nullable(); // hex #rrggbg (volet 2)
            $t->string('icon', 50)->nullable(); // nom d'icône lucide (volet 2)
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->decimal('budget_total', 18, 4)->nullable(); // prévisionnel global (volet 4) — décimal, jamais flottant
            $t->timestamps();

            $t->index(['household_id', 'status']);
            $t->index(['household_id', 'kind']);
        });

        Schema::create('project_tasks', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete(); // isolation foyer au niveau colonne (règle 3)
            $t->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $t->uuid('parent_task_id')->nullable(); // sous-tâche ; FK auto-référencée ajoutée après coup (voir Schema::table plus bas)
            $t->string('title', 200);
            $t->text('description')->nullable();
            $t->string('status', 10)->default('a_faire'); // a_faire|en_cours|fait
            $t->string('priority', 10)->default('normale'); // faible|normale|haute|urgente
            $t->foreignId('assignee_user_id')->nullable()->constrained('users')->nullOnDelete(); // responsable (volet 5)
            $t->date('due_date')->nullable(); // échéance (volet 5)
            $t->boolean('is_milestone')->default(false); // jalon (volet 5)
            $t->timestamp('completed_at')->nullable(); // posé serveur quand status = fait (jamais côté client)
            $t->integer('position')->default(0);
            $t->timestamps();

            $t->index(['project_id', 'status']);
            $t->index('parent_task_id');
        });

        // PostgreSQL exige que la colonne référencée porte déjà une contrainte d'unicité au moment de
        // déclarer une FK : la primaire n'existe qu'une fois la table créée → on ajoute la FK
        // auto-référencée dans un second temps (parent supprimé → la sous-tâche devient racine).
        Schema::table('project_tasks', function (Blueprint $t) {
            $t->foreign('parent_task_id')->references('id')->on('project_tasks')->nullOnDelete();
        });

        Schema::create('project_task_comments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('project_task_id')->constrained('project_tasks')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->text('body');
            $t->timestamps();

            $t->index(['project_task_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_task_comments');
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('projects');
    }
};
