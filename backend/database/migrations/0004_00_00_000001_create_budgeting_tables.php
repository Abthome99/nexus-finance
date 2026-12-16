<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->string('icon', 32)->nullable();
            $table->string('color', 16)->default('#6366f1');
            $table->uuid('parent_id')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->string('normalized_name')->index(); // minuscules sans accents pour matching imports
            $table->uuid('category_id')->nullable();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id');
            $table->uuid('category_id')->nullable();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('amount_limit', 18, 4);
            $table->decimal('warn_at_percent', 5, 2)->default(80.00); // alerte à 80 % par défaut
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('merchants');
        Schema::dropIfExists('categories');
    }
};
