<?php

namespace App\Services;

class SimulationService
{
    /**
     * Simule un achat immobilier : apport, crédit (annuités constantes),
     * taux d'effort et impact sur l'épargne mensuelle disponible.
     *
     * @return array{monthlyPayment: number, totalInterest: number, effortRatio: number|null, affordableIncomeNeeded: number|null}
     */
    public static function simulateRealEstate(float $price, float $downPayment, float $annualRatePct, int $years, ?float $monthlyIncome = null): array
    {
        $loan = round($price - $downPayment, 2);
        if ($loan <= 0) {
            throw new \InvalidArgumentException('Apport supérieur ou égal au prix : pas de crédit.');
        }

        $result = AmortizationService::buildSchedule($loan, $annualRatePct, $years * 12);
        $payment = $result['monthlyPayment'];
        $effortRatio = $monthlyIncome > 0 ? round($payment / $monthlyIncome * 100, 1) : null;

        // Règle bancaire usuelle : mensalité ≤ 35 % du revenu (taux d'effort).
        return [
            'loan_amount' => $loan,
            'monthly_payment' => $payment,
            'total_interest' => $result['totalInterest'],
            'effort_ratio_percent' => $effortRatio,
            'affordability_warning' => $effortRatio !== null && $effortRatio > 35,
            'income_needed_for_35pct' => round($payment / 0.35, 2),
        ];
    }

    /**
     * Capacité d'épargne mensuelle : revenus − dépenses récurrentes connues.
     */
    public static function savingCapacity(float $income, float $recurringExpenses): array
    {
        $net = round($income - $recurringExpenses, 2);
        return [
            'monthly_saving_capacity' => max(0.0, $net),
            'yearly_projection' => round(max(0.0, $net) * 12, 2),
            'is_negative' => $net < 0,
        ];
    }
}
