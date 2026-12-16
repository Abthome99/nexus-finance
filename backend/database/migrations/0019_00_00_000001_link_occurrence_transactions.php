<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Phase B — rattachement transaction comptable ↔ échéance récurrente.
 * La contrainte UNIQUE sur occurrences.transaction_id (ici occurrence_id côté
 * transactions) garantit au niveau PostgreSQL qu'une échéance ne peut jamais
 * être comptabilisée deux fois, même par injection directe ou course applicative.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'occurrence_id')) {
                $table->unsignedBigInteger('occurrence_id')->nullable();
            }
        });

        // FK + unicité : une transaction ne pointe que vers UNE échéance, et une
        // échéance ne peut avoir QU'UNE transaction comptable.
        DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_occurrence_fk '
            . 'FOREIGN KEY (occurrence_id) REFERENCES recurring_occurrences(id) ON DELETE SET NULL');
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS transactions_occurrence_unique '
            . 'ON transactions (occurrence_id)');
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_occurrence_unique');
        });
        DB::statement('ALTER TABLE transactions DROP CONSTRAINT IF EXISTS transactions_occurrence_fk');
        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasColumn('transactions', 'occurrence_id')) {
                $table->dropColumn('occurrence_id');
            }
        });
    }
};