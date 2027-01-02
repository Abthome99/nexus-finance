<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Abonnements & paiements récurrents (Module 9) : souscriptions + échéances générées. */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->string('name', 150);
            $t->decimal('amount', 18, 4);
            $t->string('frequency', 10)->default('monthly'); // monthly|yearly|weekly
            $t->date('first_charge');
            $t->unsignedTinyInteger('due_day')->nullable(); // jour de prélèvement 1-31 (mensuel)
            $t->foreignUuid('account_id')->nullable()->constrained()->nullOnDelete();
            $t->string('category', 100)->nullable();
            $t->string('status', 20)->default('active'); // active|closed
            $t->timestamps();

            $t->index(['household_id', 'status']);
        });

        Schema::create('subscription_occurrences', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('subscription_id')->constrained()->cascadeOnDelete();
            $t->date('due_date');
            $t->decimal('amount', 18, 4);
            $t->string('status', 20)->default('planned'); // planned|overdue|paid|skipped
            $t->uuid('transaction_id')->nullable(); // anti-double : une échéance = une transaction max
            $t->timestamps();

            $t->unique(['subscription_id', 'due_date']); // idempotence de génération
            $t->index(['status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_occurrences');
        Schema::dropIfExists('subscriptions');
    }
};