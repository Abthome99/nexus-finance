<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sens de l'opération détecté à l'import (income|expense|null) : corrige la confusion
 * Débit/Crédit sur les relevés français sans signe explicite (addendum §21).
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('bank_import_items') && ! Schema::hasColumn('bank_import_items', 'direction')) {
            Schema::table('bank_import_items', function (Blueprint $t) {
                $t->string('direction', 10)->nullable()->after('is_duplicate');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bank_import_items') && Schema::hasColumn('bank_import_items', 'direction')) {
            Schema::table('bank_import_items', function (Blueprint $t) {
                $t->dropColumn('direction');
            });
        }
    }
};
