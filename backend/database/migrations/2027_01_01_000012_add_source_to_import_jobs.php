<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Source du job d'import (csv | pdf) + chemin du fichier source — migration additive réversible. */
    public function up(): void
    {
        Schema::table('import_jobs', function (Blueprint $t) {
            $t->string('source', 10)->default('csv')->after('filename');
            $t->string('file_path', 500)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('import_jobs', function (Blueprint $t) {
            $t->dropColumn(['source', 'file_path']);
        });
    }
};