<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jour de prélèvement (1-31) pour les crédits — répercuté automatiquement
     * sur la charge fixe mensuelle liée (synchronisation crédit → charges).
     */
    public function up(): void
    {
        if (!Schema::hasColumn('loans', 'due_day')) {
            Schema::table('loans', function (Blueprint $table) {
                $table->smallInteger('due_day')->nullable()->after('insurance_monthly');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('loans', 'due_day')) {
            Schema::table('loans', function (Blueprint $table) {
                $table->dropColumn('due_day');
            });
        }
    }
};
