<?php

namespace App\Modules\Forecasts\Services;

use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;

/**
 * Prévisions financières (Module 13) : projections à 7/30/60/90 jours.
 * Hypothèses HONNÊTES et explicites : moyenne mobile des N derniers mois de
 * revenus/dépenses réels du foyer (aucune donnée inventée). Les échéances
 * d'abonnements planned/overdue sont ajoutées au calendrier réel.
 * Le niveau d'incertitude est signalé (pas de fausse précision).
 */
class ForecastService
{
    public const HORIZONS = [7, 30, 60, 90];
    public const HISTORY_MONTHS = 6;

    /**
     * @return array<string, mixed> projection par horizon
     */
    public function project(Household $household): array
    {
        $today = Carbon::today();
        $startOfHistory = $today->copy()->subMonths(self::HISTORY_MONTHS);

        // Revenus/dépenses mensuels réels sur la fenêtre d'historique.
        $monthly = Transaction::where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense'])
            ->where('entry_date', '>=', $startOfHistory->toDateString())
            ->get()
            ->groupBy(function (Transaction $t) {
                return $t->entry_date->format('Y-m');
            });

        $monthsCount = max(1, $monthly->count());
        $avgIncome = '0';
        $avgExpense = '0';
        foreach ($monthly as $rows) {
            $income = '0';
            $expense = '0';
            foreach ($rows as $t) {
                if ($t->type === 'revenu') {
                    $income = bcadd($income, (string) $t->amount, 4);
                } else {
                    $expense = bcadd($expense, (string) $t->amount, 4);
                }
            }
            $avgIncome = bcadd($avgIncome, $income, 4);
            $avgExpense = bcadd($avgExpense, $expense, 4);
        }
        $avgIncome = bcdiv($avgIncome, (string) $monthsCount, 4);
        $avgExpense = bcdiv($avgExpense, (string) $monthsCount, 4);

        // Échéances d'abonnements à venir (calendrier réel, pas inventé).
        $chargeTotals = [];
        foreach (self::HORIZONS as $days) {
            $end = $today->copy()->addDays($days)->toDateString();
            $chargeTotals[$days] = $this->upcomingSubscriptionCharges($household, $today->toDateString(), $end);
        }

        $projections = [];
        foreach (self::HORIZONS as $days) {
            $factor = bcdiv((string) $days, '30', 6); // prorata mensuel
            $incomeProj = bcmul($avgIncome, $factor, 4);
            $expenseBase = bcmul($avgExpense, $factor, 4);
            $expenseProj = bcadd($expenseBase, $chargeTotals[$days], 4);

            $projections[] = [
                'horizon_days' => $days,
                'projected_income' => $incomeProj,
                'projected_expense' => $expenseProj,
                'projected_net' => bcsub($incomeProj, $expenseProj, 4),
                'subscriptions_due' => $chargeTotals[$days],
                'assumptions' => [
                    'method' => 'moyenne_mobile_'.$monthsCount.'_mois',
                    'avg_monthly_income' => $avgIncome,
                    'avg_monthly_expense' => $avgExpense,
                    'uncertainty' => $monthsCount < 3 ? 'elevee_historique_court' : 'moderee',
                ],
            ];
        }

        return [
            'generated_at' => $today->toDateString(),
            'history_months' => $monthsCount,
            'projections' => $projections,
        ];
    }

    /** Somme des échéances abonnements planned/overdue entre deux dates (calendrier réel). */
    private function upcomingSubscriptionCharges(Household $household, string $from, string $to): string
    {
        $total = '0';
        $subscriptions = \App\Modules\Subscriptions\Models\Subscription::where('household_id', $household->id)
            ->where('status', 'active')
            ->get();

        foreach ($subscriptions as $subscription) {
            $occurrences = $subscription->occurrences()
                ->whereIn('status', ['planned', 'overdue'])
                ->whereBetween('due_date', [$from, $to])
                ->get();

            foreach ($occurrences as $occurrence) {
                $total = bcadd($total, (string) $occurrence->amount, 4);
            }
        }

        return $total;
    }
}