<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Transaction;
use Illuminate\Database\Facades\DB;

class DashboardService
{
    /**
     * Indicateurs consolidés du dashboard pour un foyer et une période.
     */
    public function summary(string $householdId, string $periodStart, string $periodEnd): array
    {
        return DB::transaction(function () use ($householdId, $periodStart, $periodEnd) {
            // Soldes de comptes (initial + mouvements nets).
            $accounts = Account::where('household_id', $householdId)->get();
            $totalBalance = $accounts->sum(fn ($a) => $this->accountBalance($a));

            // Revenus / dépenses sur la période.
            $income = Transaction::whereBetween('date', [$periodStart, $periodEnd])
                ->where('household_id', $householdId)
                ->whereIn('type', ['income', 'refund'])
                ->sum('amount');

            $expense = Transaction::whereBetween('date', [$periodStart, $periodEnd])
                ->where('household_id', $householdId)
                ->whereIn('type', ['expense'])
                ->sum('amount');

            // Budgets consommés sur la période.
            $budgets = Budget::where('household_id', $householdId)->get()
                ->map(fn ($b) => [
                    'limit' => (float) $b->amount_limit,
                    'consumed' => $this->budgetConsumption($householdId, $b),
                ]);

            return [
                'total_balance' => round((float) $totalBalance, 2),
                'income' => round((float) $income, 2),
                'expense' => round((float) $expense, 2),
                'savings_rate' => $income > 0 ? round(($income - $expense) / $income * 100, 1) : 0,
                'budgets' => $budgets,
            ];
        });
    }

    private function accountBalance(Account $a): float
    {
        return Transaction::where('account_id_to', $a->id)
            ->whereIn('type', ['income', 'refund', 'transfer'])
            ->sum('amount')
            - Transaction::where('account_id_from', $a->id)->sum('amount')
            + (float) $a->initial_balance;
    }

    private function budgetConsumption(string $householdId, Budget $b): float
    {
        return 0.0; // agrégat dépenses catégorie sur [period_start; period_end]
    }
}
