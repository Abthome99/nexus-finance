<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->enum('type', ['asset', 'liability', 'income', 'expense', 'equity']);
            $table->uuid('parent_id')->nullable();
            $table->foreignUuid('household_id')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('accounting_books', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->date('opened_at');
            $table->date('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id');
            $table->date('date');
            $table->string('description');
            $table->enum('source', ['manual', 'import', 'subscription', 'automation'])->default('manual');
            $table->string('external_ref')->nullable();
            $table->enum('status', ['draft', 'posted', 'voided'])->default('draft');
            $table->timestamps();

            // Idempotence imports : une même source+référence ne crée pas de doublon.
            $table->unique(['source', 'external_ref']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->uuid('account_id');
            $table->decimal('debit', 18, 4)->default(0);
            $table->decimal('credit', 18, 4)->default(0);
            $table->timestamps();

        });

        // Garde-fou comptable PostgreSQL : un débit ET un crédit simultanés sont interdits,
        // et jamais les deux à zéro.
        DB::statement("ALTER TABLE journal_lines ADD CONSTRAINT chk_line_single_sign CHECK (NOT (debit > 0 AND credit > 0))");
        DB::statement("ALTER TABLE journal_lines ADD CONSTRAINT chk_line_not_zero CHECK ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0))");

    }

    public function down(): void
    {
        DB::statement("ALTER TABLE journal_lines DROP CONSTRAINT IF EXISTS chk_line_single_sign");
        DB::statement("ALTER TABLE journal_lines DROP CONSTRAINT IF EXISTS chk_line_not_zero");
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('accounting_books');
        Schema::dropIfExists('chart_of_accounts');
    }
};
