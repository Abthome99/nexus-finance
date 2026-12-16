<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cohérence de typage : journal_lines.id est un bigint (bigIncrements),
 * or transactions.journal_line_id avait été déclaré uuid (migration 0003).
 * Conversion en bigint — table vide à ce stade, aucun risque de perte.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_journal_line_id_foreign');
        DB::statement('ALTER TABLE transactions ALTER COLUMN journal_line_id TYPE bigint USING NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE transactions ALTER COLUMN journal_line_id TYPE uuid USING NULL');
    }
};
