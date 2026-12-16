<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id');
            $table->string('name');
            $table->jsonb('trigger'); // {type:'balance_below'|'budget_exceeded'|'due_date_soon', params:{...}}
            $table->jsonb('actions');  // [{type:'notification'|'alert_email_local', params:{...}}]
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id');
            $table->enum('status', ['triggered', 'skipped', 'failed']);
            $table->jsonb('context'); // données au moment du déclenchement
            $table->timestamp('run_at');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('household_id');
            $table->uuid('user_id')->nullable(); // null = tous les membres du foyer
            $table->enum('type', ['budget_warning', 'budget_exceeded', 'balance_alert', 'due_reminder', 'subscription_detected', 'anomaly']);
            $table->string('title');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automation_rules');
    }
};
