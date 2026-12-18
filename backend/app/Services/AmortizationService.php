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

    /** Mensualité (annuité française constante) — taux en % annuel nominal. */
    public function monthlyPayment(float $principal, float $ratePct, int $months): float
    {
        if ($principal <= 0 || $months <= 0) {
            return 0.0;
        }
        $r = $ratePct / 100 / 12;
        if (abs($r) < 1e-9) {
            return round($principal / $months, 2);
        }
        return round(($principal * $r) / (1 - pow(1 + $r, -$months)), 2);
    }

    /**
     * Échéancier détaillé mois par mois (dates optionnelles). La dernière ligne
     * est ajustée au centime : le capital est exactement amorti, aucun résidu.
     *
     * @return list<array{period:int,date:string,balance_start:float,payment:float,interest:float,principal_part:float,balance_end:float,cumulative_interest:float}>
     */
    public function schedule(float $principal, float $ratePct, int $months, ?string $startDate = null): array
    {
        $rows = [];
        if ($principal <= 0 || $months < 1) {
            return $rows;
        }
        $r = $ratePct / 100 / 12;
        $payment = $this->monthlyPayment($principal, $ratePct, $months);
        $balance = round($principal, 2);
        $cumulativeInterest = 0.0;

        for ($i = 1; $i <= $months && $balance > 0; $i++) {
            $isLast = ($i === $months) || ($i >= $months - 0);
            $interest = round($balance * $r, 2);

            if ($isLast) {
                // Dernière échéance : paiement ajusté pour éteindre exactement le capital.
                $principalPart = round($balance, 2);
                $paymentForMonth = round($balance + $interest, 2);
            } else {
                $principalPart = round(min($balance, $payment - $interest), 2);
                if ($principalPart <= 0) {
                    break; // mensualité insuffisante pour réduire le capital
                }
                $paymentForMonth = $payment;
            }

            $date = '';
            if ($startDate) {
                try {
                    $d = new \DateTimeImmutable($startDate);
                    $date = $d->modify('+' . ($i - 1) . ' month')->format('Y-m-d');
                } catch (\Throwable) { /* date non parseable → vide */ }
            }

            $rows[] = [
                'period' => $i,
                'date' => $date,
                'balance_start' => round($balance, 2),
                'payment' => $paymentForMonth,
                'interest' => $interest,
                'principal_part' => $principalPart,
                'balance_end' => round(max(0, $balance - $principalPart), 2),
                'cumulative_interest' => round($cumulativeInterest + $interest, 2),
            ];

            $balance = round(max(0, $balance - $principalPart), 2);
            $cumulativeInterest = round($cumulativeInterest + $interest, 2);
        }

        return $rows;
    }

    /**
     * Simulation de remboursement anticipé : mensualité supplémentaire permanente
     * et/ou versement ponctuel à un mois donné.
     *
     * @return array{months_standard:int, months_simulated:int|null, interest_standard:float, interest_simulated:float, interest_saved:float, monthly_extra:float, balance_final:float}
     */
    public function simulateEarlyPayoff(float $principal, float $ratePct, int $months, float $extraMonthly = 0.0, ?int $lumpAtMonth = null, float $lumpAmount = 0.0): array
    {
        $std = $this->schedule($principal, $ratePct, $months);
        $interestStd = $std !== [] ? (float) end($std)['cumulative_interest'] : 0.0;
        $basePayment = $this->monthlyPayment($principal, $ratePct, $months);

        $balance = round($principal, 2);
        $r = $ratePct / 100 / 12;
        $cumInterest = 0.0;
        $month = 0;

        while ($balance > 0.01 && $month < 1200) {
            $month++;
            $interest = round($balance * $r, 2);
            $cumInterest = round($cumInterest + $interest, 2);

            $lump = ($lumpAtMonth !== null && $lumpAmount > 0 && $month === $lumpAtMonth) ? $lumpAmount : 0.0;
            $pay = $basePayment + max(0.0, $extraMonthly) + $lump;
            $principalPart = round(min($balance, $pay - $interest), 2);

            if ($principalPart <= 0) {
                break; // versements insuffisants pour réduire le capital
            }
            $balance = round($balance - $principalPart, 2);
        }

        return [
            'months_standard' => $months,
            'months_simulated' => ($balance > 0.01) ? null : $month,
            'interest_standard' => round($interestStd, 2),
            'interest_simulated' => $cumInterest,
            'interest_saved' => round($interestStd - $cumInterest, 2),
            'monthly_extra' => round($extraMonthly, 2),
            'balance_final' => round($balance, 2),
        ];
    }
}
