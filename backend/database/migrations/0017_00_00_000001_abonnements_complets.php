<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Module 5 (spec utilisateur) — abonnements complets :
 * date de souscription, période d'essai + sa fin, conditions de renouvellement,
 * statuts étendus « trial » (en période d'essai) et « expired » (expiré).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('subscriptions', 'subscribed_at')) {
                $table->date('subscribed_at')->nullable()->after('first_charge');
            }
            if (! Schema::hasColumn('subscriptions', 'trial_end_date')) {
                $table->date('trial_end_date')->nullable();
            }
            if (! Schema::hasColumn('subscriptions', 'renewal_conditions')) {
                $table->text('renewal_conditions')->nullable();
            }
        });

        DB::statement("ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_status_check");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check "
            . "CHECK (status IN ('active','trial','paused','suspended','cancelled','terminated','expired','archived'))");
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            foreach (['subscribed_at', 'trial_end_date', 'renewal_conditions'] as $col) {
                if (Schema::hasColumn('subscriptions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        DB::statement("ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_status_check");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check "
            . "CHECK (status IN ('active','paused','suspended','cancelled','terminated','archived'))");
    }
};