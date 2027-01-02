<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * §4A volets 8 et 11 :
     * - project_documents : fichiers rattachés aux projets (devis, contrats, factures,
     *   justificatifs, photos…) — stockage LOCAL uniquement (règle 4 : aucun cloud).
     * - project_activities : journal d'activité traçable (qui a fait quoi, quand) — volet 11.
     */
    public function up(): void
    {
        Schema::create('project_documents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('kind', 20)->default('autre'); // devis|contrat|facture|justificatif|photo|autre
            $t->string('file_path', 500);
            $t->string('original_name', 255);
            $t->string('mime', 100)->nullable();
            $t->unsignedBigInteger('size')->nullable(); // octets
            $t->text('note')->nullable();
            $t->timestamps();

            $t->index(['project_id', 'created_at']);
        });

        Schema::create('project_activities', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            // projet_id nullOnDelete : le journal d'activité SURVIT à la suppression du projet (traçabilité).
            $t->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 50);
            $t->string('entity_type', 30)->nullable();
            $t->string('entity_id', 36)->nullable();
            $t->json('payload')->nullable();
            $t->timestamps();

            $t->index(['project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_activities');
        Schema::dropIfExists('project_documents');
    }
};
