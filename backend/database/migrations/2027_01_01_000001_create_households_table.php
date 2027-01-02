<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Foyers (espaces personnels/familiaux) — racine d'isolation de toutes les données. */
    public function up(): void
    {
        Schema::create('households', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 255);
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('household_members', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 20)->default('member'); // owner | admin | member
            $t->timestamps();

            $t->unique(['household_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('household_members');
        Schema::dropIfExists('households');
    }
};