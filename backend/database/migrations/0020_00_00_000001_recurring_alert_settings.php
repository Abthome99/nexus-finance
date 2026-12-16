<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Phase C — réglages des alertes récurrentes par foyer :
 * seuils configurables (30/15/7/3 jours) + activation des alertes spécifiques.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_alert_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id')->unique()->constrained('households')->cascadeOnDelete();
            $table->boolean('threshold_30')->default(true);
            $table->boolean('threshold_15')->default(true);
            $table->boolean('threshold_7')->default(true);
            $table->boolean('threshold_3')->default(true);
            $table->boolean('threshold_day_of_due')->default(true);
            $table->boolean('alert_missed')->default(true);
            $table->boolean('alert_trial_end')->default(true);
            $table->jsonb('specific_flags')->default('{"price_increase":true,"double_debit":true,"forgotten":true}');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_alert_settings');
    }
};