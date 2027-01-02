<?php

namespace App\Modules\Loans\Services;

use App\Modules\Loans\Models\Loan;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Crédits & emprunts (Module 11) : mensualité par annuité constante,
 * échéancier daté depuis la vraie souscription, capital restant dû recalculé.
 * Tous les calculs en bcmath — jamais de flottants pour l'argent.
 * Taux 0 % géré explicitement (division évitée : mensualité = capital/n).
 */
class AmortizationService
{
    /** Mensualité (annuité constante), arrondie au centime. */
    public function monthlyPayment(Loan $loan): string
    {
        $capital = (string) $loan->capital_initial;
        $n = (int) $loan->duration_months;
        $annualRatePct = (string) $loan->interest_rate;

        if ($n <= 0) {
            throw new InvalidArgumentException('La durée du crédit doit être positive.');
        }

        if (bccomp($annualRatePct, '0', 6) === 0) {
            return number_format((float) bcdiv($capital, (string) $n, 2), 2, '.', '');
        }

        // r = taux mensuel décimal ; formule : C * r / (1 - (1+r)^-n)
        $r = bcdiv($annualRatePct, '1200', 10); // % annuel → taux mensuel décimal
        $onePlusR = bcadd('1', $r, 10);
        $denom = bcsub('1', bcpow($onePlusR, (string) (0 - $n), 10), 10);

        if (bccomp($denom, '0', 10) === 0) {
            throw new InvalidArgumentException('Calcul impossible : dénominateur nul.');
        }

        $payment = bcdiv(bcmul($capital, $r, 10), $denom, 2);

        return number_format((float) $payment, 2, '.', '');
    }

    /**
     * Échéancier complet : pour chaque mois, intérets / capital / capital restant dû,
     * daté depuis la vraie souscription (start_date), en respectant le jour de prélèvement.
     *
     * @return array<int, array{index: int, date: string, payment: string, interest: string, principal: string, remaining: string}>
     */
    public function schedule(Loan $loan): array
    {
        $payment = $this->monthlyPayment($loan);
        $capital = (string) $loan->capital_initial;
        $n = (int) $loan->duration_months;
        $r = bccomp((string) $loan->interest_rate, '0', 6) === 0
            ? '0'
            : bcdiv((string) $loan->interest_rate, '1200', 10);

        $rows = [];
        $remaining = $capital;
        $start = Carbon::parse($loan->start_date);
        $dueDay = $loan->due_day;

        for ($i = 1; $i <= $n; $i++) {
            $date = $start->copy()->addMonthsNoOverflow($i - 1);
            if ($dueDay !== null) {
                $date = $date->copy()->day(min($dueDay, 28)); // jour de prélèvement borné (sécurité mois courts)
            }

            $interest = bcdiv(bcmul($remaining, $r, 10), '1', 2);
            if ($r === '0') {
                $interest = '0.00';
            }

            if ($i === $n) {
                // Dernière échéance : elle absorbe le résidu d'arrondi → solde exactement 0.00.
                $principal = $remaining;
                $payment = bcadd($interest, $principal, 2);
                $remaining = '0.00';
            } else {
                $principal = bcsub($payment, $interest, 2);
                $remaining = bcsub($remaining, $principal, 2);
                if (bccomp($remaining, '0', 2) < 0) {
                    $principal = bcadd($principal, $remaining, 2);
                    $remaining = '0.00';
                }
            }

            $rows[] = [
                'index' => $i,
                'date' => $date->toDateString(),
                'payment' => $payment,
                'interest' => $interest,
                'principal' => $principal,
                'remaining' => $remaining,
            ];
        }

        return $rows;
    }

    /** Capital restant dû aujourd'hui : itération mois par mois depuis la souscription jusqu'à ce mois. */
    public function remainingCapital(Loan $loan): string
    {
        $schedule = $this->schedule($loan);
        $today = Carbon::today();

        $passed = 0;
        foreach ($schedule as $row) {
            if (Carbon::parse($row['date'])->lte($today)) {
                $passed++;
            } else {
                break;
            }
        }

        if ($passed === 0) {
            return (string) $loan->capital_initial;
        }
        if ($passed >= count($schedule)) {
            return '0.00';
        }

        return $schedule[$passed - 1]['remaining'];
    }

    /** Coût total du crédit : sommes des intérêts + assurance sur la durée. */
    public function totalCost(Loan $loan): array
    {
        $schedule = $this->schedule($loan);
        $interestTotal = '0.00';
        foreach ($schedule as $row) {
            $interestTotal = bcadd($interestTotal, $row['interest'], 2);
        }
        $insuranceTotal = bcmul((string) $loan->insurance_monthly, (string) count($schedule), 2);
        $principalTotal = bcmul((string) $loan->capital_initial, '1', 2);

        return [
            'principal' => $principalTotal,
            'interest' => $interestTotal,
            'insurance' => $insuranceTotal,
            'total' => bcadd(bcadd($principalTotal, $interestTotal, 2), $insuranceTotal, 2),
        ];
    }

    /** Prochaine échéance : première date > aujourd'hui de l'échéancier. */
    public function nextDueDate(Loan $loan): ?string
    {
        $today = Carbon::today();
        foreach ($this->schedule($loan) as $row) {
            if (Carbon::parse($row['date'])->gt($today)) {
                return $row['date'];
            }
        }

        return null;
    }
}