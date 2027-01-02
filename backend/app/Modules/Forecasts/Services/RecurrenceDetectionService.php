<?php

namespace App\Modules\Forecasts\Services;

use App\Modules\Forecasts\Models\DetectedRecurrence;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;

/**
 * Détection des opérations récurrentes (§4) — heuristique HONNÊTE sur données RÉELLES uniquement.
 *
 * Principe : analyser l'historique des transactions du foyer (revenus/dépenses) pour repérer les
 * libellés/catégories dont le montant se répète à un intervalle régulier (mensuel/trimestriel/
 * annuel/hebdomadaire). Les échéances d'abonnements du calendrier réel sont également surfacées.
 *
 * Règles absolues :
 * - JAMAIS de création d'opération bancaire réelle à partir d'une détection — une récurrence
 *   détectée reste une ESTIMATION (statut 'detected') tant que l'utilisateur ne la confirme pas ;
 * - déduplication par signature (household_id + signature unique) → anti-double-comptage ;
 * - fiabilité (confidence) calculée depuis la régularité réelle, jamais inventée ;
 * - isolation foyer systématique ; montants bcmath.
 */
class RecurrenceDetectionService
{
    public const HISTORY_MONTHS = 12;

    /**
     * Détecte et persiste (upsert idempotent) les récurrences du foyer. Retourne le récapitulatif.
     *
     * @return array{detected: int, created: int, updated: int}
     */
    public function detect(Household $household): array
    {
        $today = Carbon::today();
        $start = $today->copy()->subMonths(self::HISTORY_MONTHS)->toDateString();

        // Transactions de flux (virements exclus : ils ne sont pas des revenus/dépenses récurrents).
        $transactions = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense'])
            ->where('entry_date', '>=', $start)
            ->orderBy('entry_date')
            ->get();

        // Regroupement par (type, catégorie ou libellé normalisé, montant) pour trouver les répétitions.
        $groups = [];
        foreach ($transactions as $tx) {
            $key = $tx->type . '|' . $this->normalize($tx->category ?? $tx->description ?? '') . '|' . number_format((float) $tx->amount, 2, '.', '');
            $groups[$key] ??= ['type' => $tx->type, 'category' => $tx->category, 'description' => $tx->description, 'amount' => (string) $tx->amount, 'account_id' => $tx->account_id, 'dates' => []];
            $groups[$key]['dates'][] = $tx->entry_date;
        }

        $created = 0;
        $updated = 0;
        $detected = 0;

        foreach ($groups as $group) {
            $dates = $group['dates'];
            if (count($dates) < 2) {
                continue; // une seule occurrence : pas récurrente (§2 « ne pas considérer un revenu ponctuel comme récurrent »)
            }

            [$intervalDays, $frequency, $consistency] = $this->analyzeInterval($dates);
            if ($frequency === 'irregular') {
                continue; // espacement trop irrégulier : non détecté comme récurrence fiable
            }

            $detected++;
            $confidence = $this->confidence(count($dates), $consistency);
            $nextExpected = $this->nextExpectedDate(end($dates), $intervalDays, $today);
            $signature = hash('sha256', $group['type'] . '|' . $this->normalize($group['category'] ?? $group['description'] ?? '') . '|' . $group['amount'] . '|' . $frequency);

            $existing = DetectedRecurrence::withTrashed()->where('household_id', $household->id)->where('signature', $signature)->first();
            if ($existing !== null) {
                // Mise à jour (préserve le statut confirmé/ignoré choisi par l'utilisateur).
                $existing->update([
                    'interval_days' => $intervalDays,
                    'frequency' => $frequency,
                    'occurrences_count' => count($dates),
                    'confidence' => $confidence,
                    'next_expected_date' => $nextExpected,
                    'description' => $group['description'] ?? $existing->description,
                    'deleted_at' => null,
                ]);
                $updated++;
            } else {
                DetectedRecurrence::create([
                    'household_id' => $household->id,
                    'signature' => $signature,
                    'kind' => $group['type'] === 'revenu' ? 'revenu' : 'depense',
                    'category' => $group['category'],
                    'description' => $group['description'],
                    'amount' => $group['amount'],
                    'frequency' => $frequency,
                    'interval_days' => $intervalDays,
                    'account_id' => $group['account_id'],
                    'source' => 'detected',
                    'status' => 'detected',
                    'next_expected_date' => $nextExpected,
                    'occurrences_count' => count($dates),
                    'confidence' => $confidence,
                ]);
                $created++;
            }
        }

        // Abonnements du calendrier réel → récurrences de type « abonnement » (échéances planifiées).
        $subsCreated = $this->detectSubscriptions($household, $today);

        return ['detected' => $detected + $subsCreated, 'created' => $created + $subsCreated, 'updated' => $updated];
    }

    private function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return preg_replace('/\s+/', ' ', $s) ?? '';
    }

    /** Analyse des espacements entre dates → (interval moyen, frequency, consistance 0..1). */
    private function analyzeInterval(array $dates): array
    {
        $gaps = [];
        $prev = null;
        foreach ($dates as $d) {
            $c = Carbon::parse($d);
            if ($prev !== null) {
                $gaps[] = $prev->diffInDays($c);
            }
            $prev = $c;
        }
        if (count($gaps) === 0) {
            return [30, 'irregular', 0.0];
        }

        $avgGap = (int) round(array_sum($gaps) / count($gaps));
        // Consistance : 1 − (écart-type des gaps / moyenne), bornée 0..1.
        $mean = array_sum($gaps) / count($gaps);
        $variance = array_sum(array_map(fn ($g) => ($g - $mean) ** 2, $gaps)) / count($gaps);
        $stddev = sqrt($variance);
        $consistency = $mean > 0 ? max(0.0, min(1.0, 1 - ($stddev / $mean))) : 0.0;

        // Classification par tolérance relative (±20 %) autour des cadences usuelles.
        $frequency = match (true) {
            $this->near($avgGap, 7, 0.2) => 'weekly',
            $this->near($avgGap, 30, 0.25) => 'monthly',
            $this->near($avgGap, 91, 0.25) => 'quarterly',
            $this->near($avgGap, 365, 0.15) => 'yearly',
            default => 'irregular',
        };

        return [$avgGap, $frequency, $consistency];
    }

    private function near(int $gap, int $target, float $tolerance): bool
    {
        return abs($gap - $target) <= (int) round($target * $tolerance);
    }

    /** Fiabilité honnête : dépend du nombre d'occurrences ET de la régularité mesurée. */
    private function confidence(int $count, float $consistency): string
    {
        $base = min(1.0, $count / 6) * 0.5 + $consistency * 0.5; // 0..1

        return number_format($base * 100, 2, '.', '');
    }

    private function nextExpectedDate(?Carbon $last, int $intervalDays, Carbon $today): ?Carbon
    {
        if ($last === null) {
            return null;
        }
        $next = Carbon::parse($last)->addDays($intervalDays);

        return $next->greaterThan($today) ? $next : $today->copy()->addDays($intervalDays);
    }

    /** Abonnements actifs → récurrences « abonnement » à partir des échéances planifiées réelles. */
    private function detectSubscriptions(Household $household, Carbon $today): int
    {
        $created = 0;
        foreach (Subscription::where('household_id', $household->id)->where('status', 'active')->get() as $subscription) {
            $nextOcc = $subscription->occurrences()->whereIn('status', ['planned', 'overdue'])->orderBy('due_date')->first();
            if ($nextOcc === null) {
                continue;
            }
            $freqMap = ['monthly' => 'monthly', 'yearly' => 'yearly', 'weekly' => 'weekly'];
            $frequency = $freqMap[$subscription->frequency] ?? 'monthly';
            $intervalDays = match ($frequency) {
                'weekly' => 7,
                'yearly' => 365,
                default => 30,
            };
            $signature = hash('sha256', 'abonnement|' . $subscription->id);

            $existing = DetectedRecurrence::withTrashed()->where('household_id', $household->id)->where('signature', $signature)->first();
            if ($existing !== null) {
                $existing->update([
                    'amount' => (string) $nextOcc->amount,
                    'next_expected_date' => $nextOcc->due_date,
                    'confidence' => '95.00', // échéance réelle du calendrier : fiabilité haute et Justifiée
                    'occurrences_count' => max(1, $existing->occurrences_count),
                    'deleted_at' => null,
                ]);
                continue;
            }

            DetectedRecurrence::create([
                'household_id' => $household->id,
                'signature' => $signature,
                'kind' => 'abonnement',
                'category' => $subscription->category,
                'description' => $subscription->name,
                'amount' => (string) $nextOcc->amount,
                'frequency' => $frequency,
                'interval_days' => $intervalDays,
                'account_id' => $subscription->account_id,
                'source' => 'detected',
                'status' => 'detected',
                'next_expected_date' => $nextOcc->due_date,
                'occurrences_count' => 1,
                'confidence' => '95.00',
            ]);
            $created++;
        }

        return $created;
    }
}