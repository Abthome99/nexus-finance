<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Assistant IA local (Module 17) : conversations + messages + journal d'outils exécutés. */
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150)->nullable();
            $t->string('model', 100)->nullable(); // modèle Ollama utilisé (tracé)
            $t->timestamps();

            $t->index(['household_id']);
        });

        Schema::create('ai_messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('ai_conversation_id')->constrained()->cascadeOnDelete();
            $t->string('role', 10); // user|assistant|system
            $t->text('content');
            $t->json('meta')->nullable(); // model, tokens, outils appelés (que lecture)
            $t->timestamps();

            $t->index(['ai_conversation_id', 'created_at']);
        });

        Schema::create('ai_tool_executions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('ai_message_id')->nullable();
            $t->string('tool', 50); // nom de l'outil métier autorisé
            $t->json('args')->nullable();
            $t->string('status', 20)->default('ok'); // ok|denied|error
            $t->timestamps();

            $t->index(['ai_message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_tool_executions');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};