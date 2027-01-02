<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Automatisations (Module 18) : règles + exécutions + notifications internes. */
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->string('trigger', 30); // balance_below|balance_above|budget_percent_exceeded|due_date_within_days
            $t->json('params')->nullable(); // seuils/jours selon le déclencheur (décimaux en JSON string)
            $t->string('action', 20)->default('notify'); // v1 : notification interne uniquement
            $t->boolean('active')->default(true);
            $t->unsignedInteger('cooldown_minutes')->default(1440); // anti-spam paramétrable
            $t->timestamps();

            $t->index(['household_id', 'active']);
        });

        Schema::create('automation_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('automation_rule_id')->constrained()->cascadeOnDelete();
            $t->date('run_date');
            $t->string('status', 20); // triggered|skipped_cooldown|no_trigger
            $t->json('details')->nullable();
            $t->timestamps();

            $t->index(['automation_rule_id', 'run_date']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('title', 150);
            $t->text('message');
            $t->string('level', 10)->default('info'); // info|warning|danger
            $t->boolean('read')->default(false);
            $t->timestamps();

            $t->index(['household_id', 'read']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automation_rules');
    }
};