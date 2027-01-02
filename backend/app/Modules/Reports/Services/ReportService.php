<?php

namespace App\Modules\Reports\Services;

use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;

/**
 * Rapports et statistiques (Module 15) — agrégats RÉELS du foyer, jamais de démo.
 * Leçons du projet absorbées :
 * - Virements EXCLU du net (jamais comptés comme revenus/dépenses).
 * - Classements à 100 % : ligne « Sans catégorie » incluse (sinon impression « données fausses »).
 * - Remboursements traités comme comptes en revenus (convention du projet VM), virements exclus.
 * - Montants en décimal bcmath.
 */
class ReportService
{
    public function summary(Household $household, ?string $from = null, ?string $to = null): array
    {
        $today = Carbon::today();
        $from ??= $today->copy()->startOfMonth()->toDateString();
        $to ??= $today->copy()->endOfMonth()->toDateString();

        $transactions = Transaction::where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense', 'remboursement']) // virement exclu par construction
            ->whereBetween('entry_date', [$from, $to])
            ->get();

        $income = '0';
        $expense = '0';
        $repayment = '0';
        foreach ($transactions as $tx) {
            match ($tx->type) {
                'revenu' => $income = bcadd($income, (string) $tx->amount, 4),
                'depense' => $expense = bcadd($expense, (string) $tx->amount, 4),
                'remboursement' => $repayment = bcadd($repayment, (string) $tx->amount, 4),
            };
        }

        // Série mensuelle (revenus/dépenses/net) sur la fenêtre.
        $monthly = [];
        $cursor = Carbon::parse($from)->startOfMonth();
        $end = Carbon::parse($to);
        while ($cursor->lte($end)) {
            $monthKey = $cursor->format('Y-m');
            $monthTx = $transactions->filter(fn (Transaction $t) => $t->entry_date?->format('Y-m') === $monthKey);

            $mIncome = '0';
            $mExpense = '0';
            foreach ($monthTx as $tx) {
                if ($tx->type === 'revenu' || $tx->type === 'remboursement') {
                    $mIncome = bcadd($mIncome, (string) $tx->amount, 4);
                } else {
                    $mExpense = bcadd($mExpense, (string) $tx->amount, 4);
                }
            }

            $monthly[] = [
                'month' => $cursor->format('m/Y'),
                'income' => $mIncome,
                'expense' => $mExpense,
                'net' => bcsub($mIncome, $mExpense, 4),
            ];
            $cursor->addMonth();
        }

        // Top catégories de dépenses — AVEC la ligne « Sans catégorie » (classement à 100 %).
        $byCategory = [];
        foreach ($transactions->where('type', 'depense') as $tx) {
            $key = $tx->category !== null && $tx->category !== '' ? $tx->category : 'Sans catégorie';
            $byCategory[$key] = bcadd($byCategory[$key] ?? '0', (string) $tx->amount, 4);
        }
        arsort($byCategory);

        $topCategories = [];
        foreach ($byCategory as $name => $total) {
            $topCategories[] = ['category' => $name, 'total' => $total];
        }

        return [
            'period' => ['from' => $from, 'to' => $to],
            'totals' => [
                'income' => $income,
                'expense' => $expense,
                'repayment' => $repayment,
                'net' => bcsub(bcadd($income, $repayment, 4), $expense, 4), // remboursements = comptes en revenus, virements exclus
            ],
            'monthly' => $monthly,
            'top_expense_categories' => $topCategories,
            'transaction_count' => $transactions->count(),
        ];
    }
}