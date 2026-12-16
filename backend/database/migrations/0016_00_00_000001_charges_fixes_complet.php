<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Module 4 (spec utilisateur) — gestion complète des charges fixes :
 * devise, dates de début/fin, mode de paiement, référence contrat,
 * numéro client, pièce justificative et statuts étendus
 * (active / suspended / cancelled=résiliiée / terminated / archived).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('subscriptions', 'currency')) {
                $table->string('currency', 3)->default('EUR')->after('amount');
            }
            if (! Schema::hasColumn('subscriptions', 'start_date')) {
                $table->date('start_date')->nullable()->after('first_charge');
            }
            if (! Schema::hasColumn('subscriptions', 'end_date')) {
                $table->date('end_date')->nullable()->after('start_date');
            }
            if (! Schema::hasColumn('subscriptions', 'payment_method')) {
                $table->string('payment_method', 40)->nullable();
            }
            if (! Schema::hasColumn('subscriptions', 'contract_reference')) {
                $table->string('contract_reference', 80)->nullable();
            }
            if (! Schema::hasColumn('subscriptions', 'client_number')) {
                $table->string('client_number', 80)->nullable();
            }
            if (! Schema::hasColumn('subscriptions', 'document_filename')) {
                $table->string('document_filename', 255)->nullable();
            }
            if (! Schema::hasColumn('subscriptions', 'document_original')) {
                $table->string('document_original', 255)->nullable();
            }
        });

        // Statuts étendus : on remplace la contrainte existante (if exists → réversible).
        DB::statement("ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_status_check");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check "
            . "CHECK (status IN ('active','paused','suspended','cancelled','terminated','archived'))");
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            foreach (['currency', 'start_date', 'end_date', 'payment_method',
                      'contract_reference', 'client_number',
                      'document_filename', 'document_original'] as $col) {
                if (Schema::hasColumn('subscriptions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        DB::statement("ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_status_check");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check "
            . "CHECK (status IN ('active','paused','cancelled'))");
    }
};