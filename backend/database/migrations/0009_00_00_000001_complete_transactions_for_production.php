<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Complément production : catégorisation des transactions + cycle de vie (voided).
 * La suppression comptable n'est jamais autorisée : on annule (status voided)
 * pour préserver l'intégrité du journal partie double.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->uuid('category_id')->nullable();
            $table->string('status', 16)->default('posted');
            $table->index(['household_id', 'date']);
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['household_id', 'date']);
            $table->dropIndex(['category_id']);
            $table->dropColumn(['category_id', 'status']);
        });
    }
};
