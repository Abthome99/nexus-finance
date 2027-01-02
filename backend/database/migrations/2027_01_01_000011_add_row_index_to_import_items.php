<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ordre déterministe des lignes d'import (traçabilité + affichage stable). */
    public function up(): void
    {
        Schema::table('import_items', function (Blueprint $t) {
            $t->unsignedInteger('row_index')->default(0)->after('import_job_id');
        });
    }

    public function down(): void
    {
        Schema::table('import_items', function (Blueprint $t) {
            $t->dropColumn('row_index');
        });
    }
};