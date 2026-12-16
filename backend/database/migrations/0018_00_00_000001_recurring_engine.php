<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Phase A du moteur récurrent : fréquences étendues (bi-mensuel, tous les 2 ans,
 * personnalisée), table des échéances générées (recurring_occurrences) avec
 * contrainte d'unicité anti-doublon, et historique des variations de tarif.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Fréquences étendues + intervalle personnalisé sur subscriptions.
        Schema::table('subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('subscriptions', 'custom_interval')) {
                $table->unsignedInteger('custom_interval')->nullable();
            }
            if (! Schema::hasColumn('subscriptions', 'custom_unit')) {
                $table->string('custom_unit', 10)->nullable();
            }
        });

        DB::statement("ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_frequency_check");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_frequency_check "
            . "CHECK (frequency IN ('daily','weekly','bi_weekly','monthly','bi_monthly','quarterly',"
            . "'semi_annual','yearly','biennial','custom'))");

        // 2) Échéances générées — une ligne par prélèvement attendu.
        Schema::create('recurring_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->date('due_date');
            $table->decimal('amount', 18, 2)->default('0');
            $table->string('currency', 3)->default('EUR');
            $table->string('status', 20)->default('planned');
            $table->timestamps();

            // Anti-doublon au niveau base : une seule échéance par abonnent et par date.
            $table->unique(['subscription_id', 'due_date'], 'occurrences_unique_due');
            $table->index(['household_id', 'due_date'], 'occurrences_household_due_idx');
            $table->index(['subscription_id', 'status'], 'occurrences_sub_status_idx');

            $table->foreignId('payment_log_id')->nullable()
                ->constrained('payment_logs')->nullOnDelete();
        });

        DB::statement("ALTER TABLE recurring_occurrences DROP CONSTRAINT IF EXISTS occurrences_status_check");
        DB::statement("ALTER TABLE recurring_occurrences ADD CONSTRAINT occurrences_status_check "
            . "CHECK (status IN ('planned','paid','pending','overdue','cancelled','disputed'))");

        // 3) Historique des variations de tarif (détection « augmentation »).
        Schema::create('recurring_price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->constrained('households')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->date('effective_from');
            $table->decimal('old_amount', 18, 2);
            $table->decimal('new_amount', 18, 2);
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['subscription_id', 'effective_from'], 'price_hist_sub_eff_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_price_history');
        Schema::dropIfExists('recurring_occurrences');

        Schema::table('subscriptions', function (Blueprint $table) {
            foreach (['custom_interval', 'custom_unit'] as $col) {
                if (Schema::hasColumn('subscriptions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        DB::statement("ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_frequency_check");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_frequency_check "
            . "CHECK (frequency IN ('daily','weekly','monthly','quarterly','semi_annual','yearly'))");
    }
};