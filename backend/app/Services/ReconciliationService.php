<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Rapprochement automatique des échéances (crédits, charges récurrentes) avec les
 * transactions bancaires. Trois niveaux de confiance :
 *  - Certaine   → application immédiate + trace en journal.
 *  - Probable   → mise en attente, confirmation utilisateur requise.
 *  - Incertaine → ignorée (aucune modification).
 * Anti-double garantie : transactions.occurrence_id porte une contrainte UNIQUE en base.
 */
class ReconciliationService
{
    public const DEFAULT_TOLERANCE_PCT = 1.0;
    public const DATE_WINDOW_BEFORE_DAYS = 7;
    public const DATE_WINDOW_AFTER_DAYS = 21;

    public function run(string $householdId, float $tolerancePct = self::DEFAULT_TOLERANCE_PCT): array
    {
        $winStart = now()->subDays(self::DATE_WINDOW_BEFORE_DAYS)->toDateString();
        $winEnd = now()->addDays(self::DATE_WINDOW_AFTER_DAYS)->toDateString();

        $subscriptions = Subscription::where('household_id', $householdId)
            ->whereIn('status', [Subscription::STATUS_ACTIVE])
            ->whereBetween('next_due_date', [$winStart, $winEnd])
            ->get();

        // Dépenses non rattachées : une transaction déjà liée à une échéance est exclue.
        $txs = Transaction::where('household_id', $householdId)
            ->where('type', 'expense')
            ->whereNull('occurrence_id')
            ->whereBetween('date', [$winStart, $winEnd])
            ->get();

        $autoCount = 0;
        $pendingCount = 0;

        foreach ($subscriptions as $sub) {
            // Les échéances EN RETARD sont aussi rapprochables : c'est typiquement
            // là que le prélèvement bancaire a déjà eu lieu sans être rattaché.
            $occurrences = DB::table('recurring_occurrences')
                ->where('household_id', $householdId)
                ->where('subscription_id', $sub->id)
                ->whereIn('status', ['planned', 'overdue'])
                ->orderBy('due_date')
                ->get();

            foreach ($occurrences as $occ) {
                // Fenêtre de dates OBLIGATOIRE : une échéance trop éloignée (passée ou
                // future au-delà de la fenêtre) ne doit jamais être rapprochée d'une
                // transaction récente — sous peine de polluer la file « probable ».
                $occDue = substr((string) $occ->due_date, 0, 10);
                if ($occDue < $winStart || $occDue > $winEnd) { continue; }

                $best = null;
                $bestScore = 0.0;
                $bestDiff = null;

                foreach ($txs as $tx) {
                    if ($tx->occurrence_id !== null) { continue; }

                    $diff = round(abs((float) $tx->amount - (float) $occ->amount), 4);
                    $toleranceEuros = max(0.5, round((float) $occ->amount * $tolerancePct / 100, 2));
                    if ($diff > $toleranceEuros) { continue; }

                    // Précondition : montant concordant (score de base 2).
                    $score = 2.0;
                    $deltaDays = (int) abs((strtotime($occDue) - strtotime(substr((string) $tx->date, 0, 10))) / 86400);
                    if ($deltaDays > self::DATE_WINDOW_AFTER_DAYS + self::DATE_WINDOW_BEFORE_DAYS) { continue; }
                    if ($deltaDays <= 3) { $score += 1.5; } elseif ($deltaDays <= 14) { $score += 0.75; }

                    $haystack = mb_strtolower((string) $tx->description);
                    $tokensHit = [];
                    foreach ($this->tokens($sub) as $token) {
                        if (str_contains($haystack, $token)) { $tokensHit[] = $token; }
                    }
                    if ($tokensHit !== []) { $score += 1.5; }

                    if ($sub->account_id !== null) {
                        $txAccounts = [(string) ($tx->account_id_from ?? ''), (string) ($tx->account_id_to ?? '')];
                        if (in_array((string) $sub->account_id, $txAccounts, true)) { $score += 0.5; }
                    }

                    if ($best === null || $score > $bestScore) {
                        $best = $tx;
                        $bestScore = $score;
                        $bestDiff = $diff;
                    }
                }

                if ($best !== null && $bestScore >= 4.0) {
                    $applied = $this->apply($householdId, $sub, $occ, $best, 'certain', $bestScore, $bestDiff, 'auto_matched');
                    if ($applied) { $autoCount++; }
                } elseif ($best !== null && $bestScore >= 2.5) {
                    $this->recordPending($householdId, $sub, $occ, $best, $bestScore, $bestDiff);
                    $pendingCount++;
                }
            }
        }

        return ['auto_matched' => $autoCount, 'pending' => $pendingCount];
    }

    public function confirm(int $logId, string $householdId): bool
    {
        $log = DB::table('reconciliation_logs')->where('id', $logId)->where('household_id', $householdId)->where('status', 'pending')->first();
        if (! $log) { return false; }

        $sub = Subscription::find($log->subscription_id);
        $occ = DB::table('recurring_occurrences')->where('id', $log->occurrence_id)->first();
        $tx = Transaction::find($log->transaction_id);
        if (! $sub || ! $occ || ! $tx || ! in_array($occ->status, ['planned', 'overdue'], true) || (int) ($tx->occurrence_id ?? 0) > 0) {
            DB::table('reconciliation_logs')->where('id', $logId)->update(['status' => 'rejected']);
            return false;
        }

        DB::beginTransaction();
        try {
            DB::table('transactions')->where('id', $tx->id)->whereNull('occurrence_id')->update([
                'occurrence_id' => $occ->id,
                'updated_at' => now(),
            ]);
            DB::table('recurring_occurrences')->where('id', $occ->id)->update(['status' => 'paid', 'updated_at' => now()]);
            // Anti-double comptabilisation : la souscription passe au cycle suivant,
            // exactement comme payOccurrence() — sinon l'échéance serait à nouveau
            // comptée en charge à venir / prévision après avoir été payée.
            $subProbe = new Subscription([
                'frequency' => (string) $sub->frequency,
                'custom_interval' => $sub->custom_interval,
                'custom_unit' => $sub->custom_unit,
            ]);
            $sub->update(['next_due_date' => $subProbe->advanceNextDue((string) $occ->due_date)]);
            DB::table('reconciliation_logs')->where('id', $logId)->update([
                'status' => 'confirmed',
                'transaction_id' => $tx->id,
                'updated_at' => now(),
            ]);
            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function reject(int $logId, string $householdId): bool
    {
        $ok = DB::table('reconciliation_logs')
            ->where('id', $logId)->where('household_id', $householdId)
            ->whereIn('status', ['pending', 'probable'])
            ->update(['status' => 'rejected', 'updated_at' => now()]);
        return $ok > 0;
    }

    private function apply(string $householdId, Subscription $sub, object $occ, Transaction $tx, string $level, float $score, ?float $diff, string $logStatus): bool
    {
        DB::beginTransaction();
        try {
            $linked = DB::table('transactions')->where('id', $tx->id)->whereNull('occurrence_id')
                ->update(['occurrence_id' => $occ->id, 'updated_at' => now()]);
            if ($linked < 1) { DB::rollBack(); return false; } // contrainte UNIQUE respectée : transaction déjà prise

            DB::table('recurring_occurrences')->where('id', $occ->id)->update(['status' => 'paid', 'updated_at' => now()]);
            $this->advanceSubscriptionCycle($sub, (string) $occ->due_date);
            DB::table('reconciliation_logs')->insert([
                'household_id' => $householdId,
                'subscription_id' => $sub->id,
                'occurrence_id' => $occ->id,
                'transaction_id' => $tx->id,
                'level' => $level,
                'score' => round($score, 2),
                'amount_diff' => $diff,
                'evidence' => json_encode(['window' => [self::DATE_WINDOW_BEFORE_DAYS, self::DATE_WINDOW_AFTER_DAYS], 'due_date' => $occ->due_date]),
                'status' => $logStatus,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private function recordPending(string $householdId, Subscription $sub, object $occ, Transaction $tx, float $score, ?float $diff): void
    {
        $exists = DB::table('reconciliation_logs')
            ->where('household_id', $householdId)
            ->where('occurrence_id', $occ->id)
            ->whereIn('status', ['pending'])
            ->exists();
        if ($exists) { return; }

        DB::table('reconciliation_logs')->insert([
            'household_id' => $householdId,
            'subscription_id' => $sub->id,
            'occurrence_id' => $occ->id,
            'transaction_id' => $tx->id,
            'level' => 'probable',
            'score' => round($score, 2),
            'amount_diff' => $diff,
            'evidence' => json_encode(['window' => [self::DATE_WINDOW_BEFORE_DAYS, self::DATE_WINDOW_AFTER_DAYS], 'due_date' => $occ->due_date]),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Avance next_due_date d'un cycle complet depuis la date réellement payée (anti-double comptabilisation). */
    private function advanceSubscriptionCycle(Subscription $sub, string $paidOccurrenceDue): void
    {
        $probe = new Subscription([
            'frequency' => (string) $sub->frequency,
            'custom_interval' => $sub->custom_interval,
            'custom_unit' => $sub->custom_unit,
        ]);
        $sub->update(['next_due_date' => $probe->advanceNextDue($paidOccurrenceDue)]);
    }

    /** Mots-clés normalisés du prêteur/organisme (mots ≥ 5 caractères + références contractuelles). */
    private function tokens(Subscription $sub): array
    {
        $text = trim((string) $sub->name) . ' ' . trim((string) ($sub->contract_reference ?? '')) . ' ' . trim((string) ($sub->client_number ?? ''));
        $parts = preg_split('/[\s\-_]+/', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter($parts, fn ($p) => strlen($p) >= 5)));
    }
}
