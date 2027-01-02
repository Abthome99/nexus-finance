<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Objectifs d'épargne + contributions (Module 8). Montants en décimal, jamais de flottant. */
    public function up(): void
    {
        Schema::create('savings_goals', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->decimal('target_amount', 18, 4);
            $t->date('target_date')->nullable();
            $t->string('status', 20)->default('active'); // active|done|paused
            $t->text('notes')->nullable();
            $t->timestamps();

            $t->index(['household_id', 'status']);
        });

        Schema::create('savings_contributions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('savings_goal_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('account_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('amount', 18, 4); // toujours positif ; le type porte le sens
            $t->string('type', 10)->default('deposit'); // deposit|withdrawal
            $t->date('contribution_date');
            $t->string('label', 255)->nullable();
            $t->timestamps();

            $t->index(['savings_goal_id', 'contribution_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_contributions');
        Schema::dropIfExists('savings_goals');
    }
};