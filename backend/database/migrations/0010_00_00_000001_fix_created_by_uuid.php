<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Correctif cohérence : les utilisateurs NEXUS portent des identifiants UUID,
 * or transactions.created_by était déclaré unsignedBigInteger (migration 0003).
 * Conversion en uuid — sans risque car aucune transaction n'a encore été insérée.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE transactions ALTER COLUMN created_by TYPE uuid USING NULL::uuid');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE transactions ALTER COLUMN created_by TYPE bigint USING NULL::bigint');
    }
};
