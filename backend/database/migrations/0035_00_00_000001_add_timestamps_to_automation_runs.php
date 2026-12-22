<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La table héritée automation_runs (0008) n'avait pas de timestamps ;
 * le service d'automatisation les renseigne — on les ajoute proprement.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('automation_runs', function (Blueprint $t) {
            if (! Schema::hasColumn('automation_runs', 'created_at')) { $t->timestamp('created_at')->nullable(); }
            if (! Schema::hasColumn('automation_runs', 'updated_at')) { $t->timestamp('updated_at')->nullable(); }
        });
    }

    public function down(): void
    {
        Schema::table('automation_runs', function (Blueprint $t) {
            foreach (['created_at', 'updated_at'] as $col) {
                if (Schema::hasColumn('automation_runs', $col)) { $t->dropColumn($col); }
            }
        });
    }
};