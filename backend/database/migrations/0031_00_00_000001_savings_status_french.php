<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le schéma hérité imposait une CHECK sur savings_goals.status (active/…).
 * Alignement sur les statuts FR du projet : open, paused, completed, cancelled.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE savings_goals DROP CONSTRAINT IF EXISTS savings_goals_status_check');
        DB::statement("ALTER TABLE savings_goals ADD CONSTRAINT savings_goals_status_check CHECK (status IN ('open', 'paused', 'completed', 'cancelled'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE savings_goals DROP CONSTRAINT IF EXISTS savings_goals_status_check');
    }
};
