<?php

namespace App\Services;

use App\Models\SavingsGoal;
use Illuminate\Support\Facades\DB;

class SavingsService
{
    /**
     * Synthèse complète du foyer : objectifs détaillés (progression exacte en bcmath —
     * jamais de flottant pour les montants), totaux et rythme réel d'épargne.
     */
    public function summaryForHousehold(string $householdId): array
    {
        $now = now();
        $goals = SavingsGoal::where('household_id', $householdId)
            ->orderBy('name')->get();

        // Agrégats par objectif en une seule passe SQL (précision PostgreSQL garantie).
        $sums = DB::table('savings_contributions')
            ->where('household_id', $householdId)
            ->selectRaw('goal_id, SUM(amount) AS total, COUNT(*) AS nb, MIN(date)::text AS first_date, MAX(date)::text AS last_date')
            ->groupBy('goal_id')->get()->keyBy('goal_id');

        $rows = [];
        $totalSaved = '0.00';
        foreach ($goals as $g) {
            $agg = $sums->get($g->id);
            $row = $this->decorateGoal($g, $agg);
            $rows[] = $row;
            $totalSaved = bcadd($totalSaved, $row['saved'], 4);
        }

        return [
            'goals' => $rows,
            'total_saved' => $totalSaved,
            'goals_count' => count($rows),
            'goals_open' => count(array_filter($rows, fn ($r) => $r['status'] === 'open')),
            'this_month_total' => $this->monthSum($householdId, $now->copy()->startOfMonth(), $now->copy()->endOfMonth()),
            'last_month_total' => $this->monthSum($householdId, $now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()),
        ];
    }

    /** Décorations d'un objectif : progression %, reste à épargner, rythme moyen, projection. */
    private function decorateGoal(SavingsGoal $g, object|null $agg): array
    {
        // Normalisation héritage : « active » (0005) équivaut à « open ».
        $status = $g->status === 'active' ? 'open' : (string) $g->status;
        if (! in_array($status, SavingsGoal::STATUSES, true)) { $status = 'open'; }

        $target = bcadd((string) $g->target_amount, '0', 4);
        $saved = bcadd((string) ($agg->total ?? '0'), '0', 4);
        $nb = (int) ($agg->nb ?? 0);

        $pct = bccomp($target, '0', 4) > 0
            ? round(min(100.0, (float) bcdiv($saved, $target, 6) * 100), 2)
            : 0.0;
        $remaining = bcsub($target, $saved, 4);
        if (bccomp($remaining, '0', 4) < 0) { $remaining = '0.00'; }

        // Rythme réel : moyenne mensuelle depuis le premier versement.
        $avgMonthly = null; $monthsToTarget = null; $estimatedDate = null; $onTrack = null;
        if ($nb > 0) {
            $first = substr((string) $agg->first_date, 0, 10);
            $spanMonths = (int) now()->diffInMonths(new \DateTimeImmutable($first), false) + 1;
            $avgMonthly = bcdiv($saved, (string) max(1, $spanMonths), 4);
            if (bccomp($remaining, '0', 4) > 0 && bccomp($avgMonthly, '0', 4) > 0) {
                $monthsToTarget = (int) ceil((float) bcdiv($remaining, $avgMonthly, 6));
                $estimatedDate = now()->modify("+$monthsToTarget months")->toDateString();
            }
        }

        if ($g->deadline && $estimatedDate !== null) {
            $onTrack = $estimatedDate <= substr((string) $g->deadline, 0, 10);
        }

        return [
            'id' => (string) $g->id,
            'name' => (string) $g->name,
            'status' => $status,
            'currency' => (string) ($g->currency ?? 'EUR'),
            'target_amount' => $target,
            'saved' => $saved,
            'pct' => $pct,
            'remaining' => $remaining,
            'contributions_count' => $nb,
            'avg_monthly' => $avgMonthly,
            'months_to_target' => $monthsToTarget,
            'estimated_date' => $estimatedDate,
            'on_track' => $onTrack,
            'deadline' => $g->deadline?->toDateString(),
            'notes' => $g->notes,
        ];
    }

    private function monthSum(string $householdId, \DateTimeInterface $start, \DateTimeInterface $end): string
    {
        $v = DB::table('savings_contributions')
            ->where('household_id', $householdId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->sum('amount');
        return number_format((float) ($v ?? 0), 2, '.', '');
    }
}
