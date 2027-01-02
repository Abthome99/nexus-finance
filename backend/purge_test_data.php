<?php
/**
 * Purge EXCLUSIF des données TEST de la base dev (nexus_finance).
 * Motifs nommés (règle projet §8) : users.email LIKE 'e2e-%@nexus.local', households.name LIKE 'E2E TEST%'.
 * Filet de sécurité : snapshot JSON écrit AVANT toute suppression (données TEST reproductibles, mais on sauvegarde quand même).
 * Suppression dans une transaction, guide par existence de colonne (orphan-safe), infrastructure non touchée.
 */
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$hhIds = DB::table('households')->where('name', 'like', 'E2E TEST%')->pluck('id')->all();
$usIds = DB::table('users')->where('email', 'like', 'e2e-%@nexus.local')->pluck('id')->all();

echo 'Foyers TEST : ' . count($hhIds) . " | utilisateurs TEST : " . count($usIds) . "\n";
if ($hhIds === [] && $usIds === []) {
    echo "Aucune donnée TEST détectée — rien à nettoyer (pas de purge aveugle).\n";
    exit(0);
}

// ---- Snapshot BEFORE (filet de sécurité, réversibilité) ----
$scratch = dirname(__DIR__, 2) . '/.hermes/profiles/nexus-finance/cache/scratch';
if (!is_dir($scratch)) {
    mkdir($scratch, 0775, true);
}
$snapPath = $scratch . '/nexus_dev_snapshot_' . date('Ymd_His') . '.json';
$infra = ['migrations', 'cache', 'cache_locks', 'sessions', 'failed_jobs', 'jobs', 'job_batches'];
$snap = [];
foreach (DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'") as $row) {
    $t = $row->tablename;
    if (in_array($t, $infra, true)) {
        continue;
    }
    $snap[$t] = DB::table($t)->limit(5000)->get()->map(fn ($r) => (array) $r)->all();
}
file_put_contents($snapPath, json_encode($snap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo 'Snapshot écrit : ' . $snapPath . ' (' . strlen(file_get_contents($snapPath)) . " octets)\n";

// ---- Suppression transactionnelle, motifs nommés, orphan-safe ----
$del = function (string $table, string $col, array $ids): void {
    if ($ids === [] || !Schema::hasTable($table) || !Schema::hasColumn($table, $col)) {
        return;
    }
    DB::table($table)->whereIn($col, $ids)->delete();
};

DB::transaction(function () use ($hhIds, $usIds, $del) {
    // Identifiants des parents TEST (pour les tables filles sans household_id direct).
    $goalIds = DB::table('savings_goals')->whereIn('household_id', $hhIds)->pluck('id')->all();
    $subIds  = DB::table('subscriptions')->whereIn('household_id', $hhIds)->pluck('id')->all();
    $jobIds  = DB::table('import_jobs')->whereIn('household_id', $hhIds)->pluck('id')->all();
    $ruleIds = DB::table('automation_rules')->whereIn('household_id', $hhIds)->pluck('id')->all();
    $convIds = DB::table('ai_conversations')->whereIn('household_id', $hhIds)->pluck('id')->all();
    $jourIds = DB::table('journals')->whereIn('household_id', $hhIds)->pluck('id')->all();

    // Petits-enfants d'abord (règle de dépendance), guidé par existence de colonne.
    $del('savings_contributions', 'goal_id', $goalIds);
    $del('subscription_occurrences', 'subscription_id', $subIds);
    $del('import_items', 'import_job_id', $jobIds);
    $del('automation_runs', 'rule_id', $ruleIds);
    $del('automation_runs', 'household_id', $hhIds);
    $del('ai_messages', 'conversation_id', $convIds);
    $del('ai_tool_executions', 'conversation_id', $convIds);
    $del('journal_lines', 'journal_id', $jourIds);

    // Tables à household_id direct.
    foreach (['accounts', 'transactions', 'budgets', 'categories', 'savings_goals', 'subscriptions', 'loans', 'assets', 'investment_positions', 'import_jobs', 'automation_rules', 'notifications', 'ai_conversations', 'journals'] as $t) {
        if (Schema::hasTable($t) && Schema::hasColumn($t, 'household_id')) {
            DB::table($t)->whereIn('household_id', $hhIds)->delete();
        }
    }

    // Adhésions + jetons Sanctum des utilisateurs TEST.
    DB::table('household_members')->whereIn('household_id', $hhIds)->delete();
    if ($usIds !== []) {
        DB::table('household_members')->whereIn('user_id', $usIds)->delete();
        DB::table('personal_access_tokens')->whereIn('tokenable_id', $usIds)->delete();
    }

    // Parents : foyers puis utilisateurs (motifs nommés uniquement).
    DB::table('households')->whereIn('id', $hhIds)->delete();
    DB::table('users')->whereIn('id', $usIds)->delete();
});

// ---- Vérification après purge ----
echo "\n=== APRÈS PURGE (comptes restants) ===\n";
foreach (['users', 'households', 'transactions', 'accounts', 'budgets', 'loans', 'subscriptions', 'import_jobs', 'journal_lines', 'personal_access_tokens'] as $t) {
    echo str_pad($t, 26) . DB::table($t)->count() . " lignes\n";
}
echo "\nTerminé. Snapshot de sécurité : $snapPath\n";
