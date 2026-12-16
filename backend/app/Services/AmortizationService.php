<?php

namespace App\Services;

class AmortizationService
{
    /**
     * Génère le tableau d'amortissement d'un prêt en capitaux constantes (méthode standard bancaire française).
     *
     * @param float  $totalCapital Capital emprunté
     * @param float  $annualRatePct Taux annuel en % (ex : 3.5)
     * @param int    $monthsNumberNombre de mensualités
     * @return array{schedule: array, monthlyPayment: float, totalInterest: float}
     */
    public static function buildSchedule(float $totalCapital, float $annualRatePct, int $monthsNumber): array
    {
        if ($totalCapital <= 0) {
            throw new \InvalidArgumentException('Capital invalide.');
        }

        // Capitalisation des intérêts par mensualité (taux annuel → taux mensuel).
        $monthlyRate = ($annualRatePct / 100) / 12;

        if ($monthlyRate == 0) {
            $payment = $totalCapital / $monthsNumber;
        } else {
            // Formule classique d'annuité constante : P × r / (1 − (1+r)^−n)
            $payment = $totalCapital * $monthlyRate / (1 - pow(1 + $monthlyRate, -$monthsNumber));
        }

        $schedule = [];
        $balance = $totalCapital;
        $totalInterest = 0.0;

        for ($m = 1; $m <= $monthsNumber; $m++) {
            $interest = round($balance * $monthlyRate, 2);
            $principal = round($payment - $interest, 2);
            $balance = round($balance - $principal, 2);
            $totalInterest += $interest;

            $schedule[] = [
                'period' => $m,
                'monthly_payment' => round($payment, 2),
                'principal_paid' => $principal,
                'interest_paid' => $interest,
                'remaining_balance' => max(0.0, $balance),
            ];
        }

        return [
            'schedule' => $schedule,
            'monthlyPayment' => round($payment, 2),
            'totalInterest' => round($totalInterest, 2),
        ];
    }
}
