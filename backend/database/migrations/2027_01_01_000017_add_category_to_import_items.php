<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** §4B : catégorie proposée par la classification automatique — ou validée/choisie par l'humain. */
    public function up(): void
    {
        Schema::table('import_items', function (Blueprint $t) {
            $t->string('category', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('import_items', function (Blueprint $t) {
            $t->dropColumn('category');
        });
    }
};
