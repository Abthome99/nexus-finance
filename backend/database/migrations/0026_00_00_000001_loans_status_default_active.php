<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Statut par défaut « active » : un crédit créé sans statut explicite doit
     * immédiatement générer sa charge fixe mensuelle (règle produit).
     */
    public function up(): void
    {
        if (Schema::hasColumn('loans', 'status')) {
            Schema::table('loans', function (Blueprint $table) {
                $table->string('status')->default('active')->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('loans', 'status')) {
            Schema::table('loans', function (Blueprint $table) {
                $table->string('status')->nullable()->change();
            });
        }
    }
};
