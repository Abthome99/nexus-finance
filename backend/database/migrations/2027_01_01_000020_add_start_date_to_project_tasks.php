<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** §4A volet 6 (planning) : date de début des tâches — permet la vue chronologique/Gantt. */
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $t) {
            $t->date('start_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $t) {
            $t->dropColumn('start_date');
        });
    }
};
