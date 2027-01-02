<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * §4A volet 8 : dossiers de documents — plans plats par projet (hiérarchie non couverte en v1).
     * La suppression d'un dossier NE SUPPRIME PAS les documents : la FK nullOnDelete les laisse
     * « non classés » (folder_id NULL) — jamais de destruction silencieuse.
     */
    public function up(): void
    {
        Schema::create('project_document_folders', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['project_id', 'created_at']);
        });

        Schema::table('project_documents', function (Blueprint $t) {
            $t->foreignUuid('folder_id')->nullable()->constrained('project_document_folders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_documents', function (Blueprint $t) {
            $t->dropForeign(['folder_id']);
            $t->dropColumn('folder_id');
        });

        Schema::dropIfExists('project_document_folders');
    }
};