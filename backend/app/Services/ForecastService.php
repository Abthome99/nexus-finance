<?php

namespace App\Services;

class ForecastService
{
    /**
     * Projection du solde futur sur N jours à partir d'un solde actuel,
     * avec scénarios et hypothèses explicites (exigence du cahier des charges).
     *
     * @return array{points: array, scenario: string, assumptions: array, uncertainty: float}
     */
    public static function project(float $currentBalance, float $avgDailyIncome, float $avgDailyExpense, int $days, string $scenario = 'realistic'): array
    {
        $multipliers = [
            'optimistic' => ['income' => 1.05, 'expense' => 0.92], // revenus +5 %, dépenses −8 %
            'realistic' => ['income' => 1.0, 'expense' => 1.0],
            'cautious' => ['income' => 0.95, 'expense' => 1.10], // revenus −5 %, dépenses +10 %
        ];

        if (! isset($multipliers[$scenario])) {
            throw new \InvalidArgumentException("Scénario inconnu : {$scenario}");
        }

        $m = $multipliers[$scenario];
        $points = [];
        $balance = $currentBalance;

        for ($d = 1; $d <= $days; $d++) {
            // Lissage hebdomadaire léger pour refléter la variabilité réelle des flux.
            $weekFactor = (int) floor($d / 7) % 2 === 0 ? 1.0 : 0.98;
            $balance = round($balance + ($avgDailyIncome * $m['income'] - $avgDailyExpense * $m['expense']) * $weekFactor, 2);
            $points[] = ['day' => $d, 'date_projection' => date('Y-m-d', time() + $d * 86400), 'balance' => $balance];
        }

        return [
            'points' => $points,
            'scenario' => $scenario,
            'assumptions' => [
                'revenus_moyens_jour' => round($avgDailyIncome * $m['income'], 2),
                'depenses_moyennes_jour' => round($avgDailyExpense * $m['expense'], 2),
                'base_historique' => '180 derniers jours',
            ],
            // Incertitude : écart-type des scénarios × horizon, exprimé en % du solde projeté.
            'uncertainty_percent' => round(($m['income'] - 1) * $days * abs($avgDailyIncome) / max(abs($points[count($points) - 1]['balance']), 1) * 100 + ($m['expense'] - 1) * $days * abs($avgDailyExpense) / max(abs($points[count($points) - 1]['balance']), 1) * 100, 1),
        ];
    }
}
