<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module « Projets » (spec approuvée 20/12) : projets, tâches/jalons,
 * liaison dépense→projet. Montants décimaux, isolation foyer, réversible.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('projects')) {
            throw new \RuntimeException('La table projects existe déjà — aucune donnée écrasée, intervention manuelle requise.');
        }

        Schema::create('projects', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->text('notes')->nullable();
            // personnel | famille | professionnel | immobilier | voyage | achat | epargne
            $t->string('type', 32)->default('personal');
            // planned | in_progress | done | archived | cancelled
            $t->string('status', 16)->default('planned');
            // low | normal | high
            $t->string('priority', 8)->default('normal');
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->decimal('budget_total', 18, 4)->nullable();
            $t->string('color', 7)->default('#8b5cf6');
            $t->timestamps();
            $t->index(['household_id', 'status']);
        });

        Schema::create('project_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $t->foreignUuid('parent_task_id')->nullable();
            $t->string('title', 200);
            $t->date('due_date')->nullable();
            $t->string('priority', 8)->default('normal');
            $t->uuid('assignee_user_id')->nullable();
            $t->boolean('is_milestone')->default(false);
            $t->integer('sort_order')->default(0);
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['project_id', 'completed_at']);
        });

        if (! Schema::hasColumn('transactions', 'project_id')) {
            Schema::table('transactions', function (Blueprint $t) {
                $t->uuid('project_id')->nullable();
            });
            DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_project_fk FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL');
        }
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            if (Schema::hasColumn('transactions', 'project_id')) {
                DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_project_fk');
                $t->dropColumn('project_id');
            }
        });
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('projects');
    }
};
