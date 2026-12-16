<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investment_portfolios', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->enum('risk_profile', ['prudent', 'balanced', 'adventurous'])->default('balanced');
            $table->timestamps();
        });

        Schema::create('investment_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('portfolio_id');
            $table->string('asset_ref'); // ISIN, ticker ou libellé local
            $table->string('name');
            $table->enum('type', ['equity', 'etf', 'fund', 'bond', 'crypto', 'other']);
            $table->decimal('quantity', 28, 10);
            $table->decimal('avg_cost_per_unit', 18, 6); // coût moyen pondéré recalculé à chaque achat
            $table->date('last_operation_at');
            $table->timestamps();
        });

        Schema::create('investment_dividends', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('position_id');
            $table->date('payment_date');
            $table->decimal('amount', 18, 4);
            $table->enum('source', ['cash', 'reinvested']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_dividends');
        Schema::dropIfExists('investment_positions');
        Schema::dropIfExists('investment_portfolios');
    }
};
