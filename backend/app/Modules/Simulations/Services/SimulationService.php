<?php

namespace App\Modules\Simulations\Services;

use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Services\AmortizationService;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Simulations financières (Module 14) — conséquences sur liquidités, dettes, budgets.
 * Calculs en bcmath uniquement ; hypothèses explicites ; aucune donnée inventée :
 * les bases proviennent des transactions/credits RÉELS du foyer.
 *
 * Scénarios v1 :
 *  - credit            : nouveau crédit → mensualité, coût total, impact reste à vivre.
 *  - early_repayment   : remboursement anticipé d'un crédit réel → économies d'intérêts.
 *  - income_change     : variation de revenus mensuels → impact net projeté sur horizon.
 *  - expense_change    : réduction/augmentation de dépenses → impact net projeté.
 */
class SimulationService
{
    public function __construct(private readonly AmortizationService $amortization) {}

    public function run(Household $household, array $scenario): array
    {
        $type = $scenario['type'] ?? null;

        return match ($type) {
            'credit' => $this->simulateNewCredit($household, $scenario),
            'early_repayment' => $this->simulateEarlyRepayment($household, $scenario),
            'income_change', 'expense_change' => $this->simulateFlowChange($household, $scenario),
            default => throw new InvalidArgumentException('Scénario inconnu (credit|early_repayment|income_change|expense_change).'),
        };
    }

    /** Nouveau crédit : mensualité annuité constante + coût total + impact sur le reste à vivre projeté. */
    private function simulateNewCredit(Household $household, array $scenario): array
    {
        $capital = $this->positiveDecimal($scenario['capital'] ?? null, 'capital');
        $rate = $this->decimal($scenario['interest_rate'] ?? 0, 'taux');
        $months = (int) ($scenario['duration_months'] ?? 0);
        if ($months <= 0) {
            throw new InvalidArgumentException('Durée du crédit obligatoire (mois).');
        }

        // Crédit virtualisé (pas persisté) pour réutiliser le moteur d'amortissement réel.
        $loan = new Loan([
            'capital_initial' => $capital,
            'interest_rate' => $rate,
            'duration_months' => $months,
            'insurance_monthly' => $this->decimal($scenario['insurance_monthly'] ?? 0, 'assurance'),
            'start_date' => Carbon::today()->addMonth()->toDateString(),
            'status' => 'active',
        ]);

        $payment = $this->amortization->monthlyPayment($loan);
        $cost = $this->amortization->totalCost($loan);

        // Base réelle : moyenne mensuelle revenus − dépenses des 6 derniers mois.
        [$avgIncome, $avgExpense] = $this->monthlyAverages($household);
        $insurance = (string) $loan->insurance_monthly;
        $newResteAvecCredit = bcsub(bcsub($avgIncome, $avgExpense, 4), bcadd($payment, $insurance, 4), 4);

        return [
            'type' => 'credit',
            'inputs' => ['capital' => $capital, 'interest_rate' => (string) $rate, 'duration_months' => $months],
            'monthly_payment' => $payment,
            'insurance_monthly' => $insurance,
            'total_cost' => $cost,
            'impact' => [
                'avg_monthly_income' => $avgIncome,
                'avg_monthly_expense' => $avgExpense,
                'reste_a_vivre_after' => $newResteAvecCredit,
                'absorbed_percent_of_income' => bccomp($avgIncome, '0', 4) > 0
                    ? number_format((float) bcdiv(bcmul(bcadd($payment, $insurance, 4), '100', 4), $avgIncome, 6), 2, '.', '')
                    : null,
            ],
            'assumptions' => ['method' => 'annuite_constante_bcmath', 'base' => 'moyennes_6_derniers_mois_reels'],
        ];
    }

    /** Remboursement anticipé d'un crédit RÉEL du foyer : économies d'intérêts exactes. */
    private function simulateEarlyRepayment(Household $household, array $scenario): array
    {
        $loan = Loan::where('id', $scenario['loan_id'] ?? '')
            ->where('household_id', $household->id)
            ->firstOrFail();

        $repayment = $this->positiveDecimal($scenario['amount'] ?? null, 'montant anticipé');
        $capital = (string) $loan->capital_initial;

        if (bccomp($repayment, $capital, 4) > 0) {
            throw new InvalidArgumentException('Le remboursement anticipé dépasse le capital initial du crédit.');
        }

        $oldPayment = $this->amortization->monthlyPayment($loan);
        $oldCost = $this->amortization->totalCost($loan);

        // Nouveau capital après anticipation (même taux, même durée → mensualité réduite).
        $newCapital = bcsub($capital, $repayment, 4);
        $virtualLoan = new Loan([
            'capital_initial' => $newCapital,
            'interest_rate' => $loan->interest_rate,
            'duration_months' => $loan->duration_months,
            'insurance_monthly' => $loan->insurance_monthly,
            'start_date' => $loan->start_date?->toDateString() ?? Carbon::today()->toDateString(),
            'status' => 'active',
        ]);

        $newPayment = $this->amortization->monthlyPayment($virtualLoan);
        $newCost = $this->amortization->totalCost($virtualLoan);

        $interestSaved = bcsub($oldCost['interest'], $newCost['interest'], 2);

        return [
            'type' => 'early_repayment',
            'loan' => ['id' => $loan->id, 'name' => $loan->name],
            'repayment' => (string) $repayment,
            'before' => ['monthly_payment' => $oldPayment, 'total_interest' => $oldCost['interest']],
            'after' => ['monthly_payment' => $newPayment, 'total_interest' => $newCost['interest'], 'remaining_capital' => $newCapital],
            'interest_saved' => $interestSaved,
            'assumptions' => ['method' => 'remise_en_cause_meme_duree', 'note' => 'frais/indemnités bancaires non inclus'],
        ];
    }

    /** Variation de revenus ou dépenses : impact projeté sur l'horizon (flux réels en base). */
    private function simulateFlowChange(Household $household, array $scenario): array
    {
        $type = $scenario['type'];
        $delta = $this->decimal($scenario['monthly_delta'] ?? null, 'variation mensuelle');
        $horizonDays = (int) ($scenario['horizon_days'] ?? 30);
        if ($horizonDays <= 0) {
            throw new InvalidArgumentException('Horizon en jours obligatoire.');
        }

        [$avgIncome, $avgExpense] = $this->monthlyAverages($household);
        $factor = bcdiv((string) $horizonDays, '30', 6);

        if ($type === 'income_change') {
            $newIncome = bcadd($avgIncome, $delta, 4);
            $projectedNet = bcsub(bcmul($newIncome, $factor, 4), bcmul($avgExpense, $factor, 4), 4);
        } else {
            $newExpense = bcadd($avgExpense, $delta, 4); // delta négatif = réduction
            $projectedNet = bcsub(bcmul($avgIncome, $factor, 4), bcmul($newExpense, $factor, 4), 4);
        }

        $baselineNet = bcsub(bcmul($avgIncome, $factor, 4), bcmul($avgExpense, $factor, 4), 4);

        return [
            'type' => $type,
            'inputs' => ['monthly_delta' => (string) $delta, 'horizon_days' => $horizonDays],
            'baseline' => ['net_projected' => $baselineNet, 'avg_income' => $avgIncome, 'avg_expense' => $avgExpense],
            'projected' => ['net' => $projectedNet],
            'net_variation' => bcsub($projectedNet, $baselineNet, 4), // = delta × jours/30 exactement
            'assumptions' => ['method' => 'moyennes_reelles_6_mois', 'linear_prorata' => true],
        ];
    }

    /** Moyennes mensuelles réelles : revenus et dépenses (virements exclus) sur 6 mois. */
    private function monthlyAverages(Household $household): array
    {
        $start = Carbon::today()->subMonths(6)->toDateString();
        $txs = Transaction::where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense'])
            ->where('entry_date', '>=', $start)
            ->get()
            ->groupBy(fn (Transaction $t) => $t->entry_date->format('Y-m'));

        $months = max(1, $txs->count());
        $income = '0';
        $expense = '0';
        foreach ($txs as $rows) {
            foreach ($rows as $t) {
                if ($t->type === 'revenu') {
                    $income = bcadd($income, (string) $t->amount, 4);
                } else {
                    $expense = bcadd($expense, (string) $t->amount, 4);
                }
            }
        }

        return [bcdiv($income, (string) $months, 4), bcdiv($expense, (string) $months, 4)];
    }

    private function decimal(mixed $raw, string $field): string
    {
        if (!is_numeric($raw)) {
            throw new InvalidArgumentException(sprintf('Champ "%s" : valeur numérique requise.', $field));
        }

        return number_format((float) $raw, 4, '.', '');
    }

    private function positiveDecimal(mixed $raw, string $field): string
    {
        $value = $this->decimal($raw, $field);
        if (bccomp($value, '0', 4) <= 0) {
            throw new InvalidArgumentException(sprintf('Champ "%s" : valeur strictement positive requise.', $field));
        }

        return $value;
    }
}