<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

/**
 * Module 11 — CRÉDITS ET EMPRUNTS :
 * table des prêts (capital, taux, durée, mensualité auto ou saisie,
 * assurance mensuelle) + statuts. L'échéancier est CALCULÉ à la demande
 * (déterministe, montants décimaux arrondis au centime) — aucune table
 * d'amortissement prégénérée inutile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('lender', 120)->nullable();
            $table->string('type', 30)->default('autre'); // pret_immobilier|credit_auto|credit_conso|autre
            $table->decimal('principal', 18, 4);
            $table->decimal('interest_rate', 6, 3)->default(0);
            $table->unsignedInteger('duration_months');
            $table->date('start_date')->nullable();
            $table->decimal('monthly_payment', 18, 4)->nullable(); // null = annuité calculée
            $table->decimal('insurance_monthly', 18, 4)->default(0);
            $table->string('status', 20)->default('active');       // active|closed
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['household_id', 'status'], 'loans_hh_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};