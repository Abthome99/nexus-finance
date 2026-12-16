<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->enum('kind', ['real_estate', 'vehicle', 'furniture', 'collectible', 'other']);
            $table->decimal('acquisition_value', 18, 4);
            $table->date('acquired_at')->nullable();
            $table->decimal('current_value', 18, 4)->nullable(); // valorisation manuelle ou assistée par IA
            $table->jsonb('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('liabilities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->enum('kind', ['mortgage', 'consumer_credit', 'overdraft', 'other']);
            $table->decimal('total_amount', 18, 4);
            $table->decimal('interest_rate', 6, 4); // taux annuel en % (ex : 3.5000)
            $table->date('due_date')->nullable();
            $table->uuid('account_id')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_amortization_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('liability_id');
            $table->date('period');
            $table->decimal('principal_paid', 18, 4);
            $table->decimal('interest_paid', 18, 4);
            $table->decimal('remaining_balance', 18, 4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_amortization_schedules');
        Schema::dropIfExists('liabilities');
        Schema::dropIfExists('assets');
    }
};
