<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->enum('type', ['cash', 'bank', 'savings', 'investment', 'loan_account']);
            $table->char('currency', 3)->default('EUR');
            $table->decimal('initial_balance', 18, 4)->default(0);
            $table->boolean('is_common')->default(false);
            $table->uuid('chart_account_id')->nullable();
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id');
            $table->date('date');
            $table->enum('type', ['income', 'expense', 'transfer', 'refund']);
            $table->uuid('account_id_from')->nullable();
            $table->uuid('account_id_to')->nullable();
            $table->decimal('amount', 18, 4);
            $table->string('description');
            $table->uuid('journal_line_id')->nullable();
            $table->string('source')->default('manual');
            $table->string('external_ref')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            // Idempotence imports : une même source + référence externe ne crée pas de doublon.
            $table->unique(['source', 'external_ref'], 'transactions_source_extref_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('accounts');
    }
};
