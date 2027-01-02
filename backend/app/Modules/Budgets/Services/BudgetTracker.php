<?php

namespace App\Modules\Budgets\Services;

use App\Modules\Budgets\Models\Budget;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\DB;

/**
 * Suivi budgétaire réel vs prévisionnel : consommation calculée depuis les transactions
 * réelles du foyer (jamais de donnée fictive), en décimal bcmath.
 * Seuils d'alerte personnalisables par défaut : 50 %, 75 %, 90 %, dépassement.
 */
class BudgetTracker
{
    public const DEFAULT_THRESHOLDS = [50, 75, 90];

    /**
     * @return array<string, mixed> vue budgétaire enrichie
     */
    public function track(Budget $budget, array $thresholds = self::DEFAULT_THRESHOLDS): array
    {
        $spent = $this->consumption($budget);

        $planned = (string) $budget->amount;
        $percent = $planned !== '0'
            ? bcdiv($spent, $planned, 6) * 100
            : '0.0000';
        $remaining = bcsub($planned, $spent, 4);

        $alert = null;
        if (bccomp($spent, $planned, 4) > 0) {
            $alert = 'depassé';
        } else {
            foreach (array_reverse($thresholds) as $seuil) {
                if (bccomp($percent, (string) $seuil, 2) >= 0) {
                    $alert = 'seuil_'.$seuil;
                    break;
                }
            }
        }

        return [
            'budget_id'      => $budget->id,
            'name'           => $budget->name,
            'category_id'    => $budget->category_id,
            'period'         => [$budget->period_start?->format('Y-m-d'), $budget->period_end?->format('Y-m-d')],
            'planned'        => $planned,
            'spent'          => $spent,
            'remaining'      => $remaining,
            'percent'        => number_format((float) $percent, 2, '.', ''),
            'alert'          => $alert,
        ];
    }

    /**
     * Consommation réelle : somme des dépenses (type = depense) du foyer,
     * rattachées à la catégorie du budget, dans sa fenêtre de période.
     * Les virements internes sont exclus par construction (type ≠ depense).
     */
    public function consumption(Budget $budget): string
    {
        $query = Transaction::query()
            ->where('household_id', $budget->household_id)
            ->where('type', 'depense')
            ->whereBetween('entry_date', [$budget->period_start, $budget->period_end]);

        if ($budget->category_id !== null) {
            $categoryName = \App\Modules\Categories\Models\Category::where('id', $budget->category_id)->value('name');
            $query->where('category', $categoryName);
        } else {
            $query->whereNull('category'); // budget global : dépenses sans catégorie
        }

        $sum = $query->sum('amount');

        return number_format((float) $sum, 4, '.', '');
    }
}