<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('bank_import_files', 'storage_path')) {
            return; // déjà en place : jamais d'écrasement silencieux
        }
        Schema::table('bank_import_files', function ($t) {
            $t->string('storage_path', 512)->nullable()->after('source_type');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bank_import_files', 'storage_path')) {
            Schema::table('bank_import_files', fn ($t) => $t->dropColumn('storage_path'));
        }
    }
};