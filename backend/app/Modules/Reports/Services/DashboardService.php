<?php

namespace App\Modules\Reports\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Savings\Models\SavingsGoal;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;

/**
 * Dashboard Cockpit (Module 19) : KPIs calculés depuis les DONNÉES RÉELLES du foyer.
 * Jamais de donnée fictive ; montants en décimal bcmath.
 * Leçon du projet absorbée : paginateurs imbriqués → ici on calcule côté serveur,
 * le frontend ne re-somme jamais un objet paginateur.
 */
class DashboardService
{
    public function build(Household $household): array
    {
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfMonth()->toDateString();
        $monthEnd = $today->copy()->endOfMonth()->toDateString();

        // ---- Comptes : solde total (initial + mouvements comptables) ----
        $accounts = Account::where('household_id', $household->id)->get();
        $totalBalance = '0';
        foreach ($accounts as $account) {
            $totalBalance = bcadd($totalBalance, $this->accountBalance($account), 4);
        }

        // ---- Revenus / dépenses du mois (virements EXCLU — règle absolue) ----
        $monthTx = Transaction::where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense'])
            ->whereBetween('entry_date', [$monthStart, $monthEnd])
            ->get();

        $income = '0';
        $expense = '0';
        foreach ($monthTx as $tx) {
            if ($tx->type === 'revenu') {
                $income = bcadd($income, (string) $tx->amount, 4);
            } else {
                $expense = bcadd($expense, (string) $tx->amount, 4);
            }
        }

        // ---- Opérations publiées SANS compte (segment orphelin — leçon du projet) ----
        $orphans = Transaction::where('household_id', $household->id)
            ->whereNull('account_id')
            ->whereIn('type', ['revenu', 'depense'])
            ->get();
        foreach ($orphans as $tx) {
            if ($tx->type === 'revenu') {
                $income = bcadd($income, (string) $tx->amount, 4);
            } else {
                $expense = bcadd($expense, (string) $tx->amount, 4);
            }
        }

        // ---- Charges fixes du mois : échéances abonnements planned/overdue dans le mois ----
        $charges = '0';
        $occurrences = SubscriptionOccurrence::whereHas('subscription', function ($q) use ($household) {
                $q->where('household_id', $household->id)->where('status', 'active');
            })
            ->whereIn('status', ['planned', 'overdue'])
            ->whereBetween('due_date', [$monthStart, $monthEnd])
            ->get();
        foreach ($occurrences as $occurrence) {
            $charges = bcadd($charges, (string) $occurrence->amount, 4);
        }

        // ---- Reste à vivre : revenus réels − charges fixes du mois ----
        $resteAVivre = bcsub($income, $charges, 4);

        // ---- Budgets avec alertes ----
        $budgetTracker = app(\App\Modules\Budgets\Services\BudgetTracker::class);
        $budgetAlerts = Budget::where('household_id', $household->id)
            ->whereBetween('period_start', [$monthStart, $monthEnd])
            ->get()
            ->map(fn (Budget $b) => $budgetTracker->track($b))
            ->filter(fn (array $t) => $t['alert'] !== null)
            ->values();

        // ---- Épargne : objectifs actifs + total cumulé ----
        $goals = SavingsGoal::where('household_id', $household->id)
            ->where('status', 'active')
            ->get();
        $savingsService = app(\App\Modules\Savings\Services\SavingsGoalService::class);
        $savingsTotal = '0';
        $goalsData = [];
        foreach ($goals as $goal) {
            $progress = $savingsService->progress($goal);
            $savingsTotal = bcadd($savingsTotal, $progress['balance'], 4);
            $goalsData[] = $progress;
        }

        return [
            'generated_at' => $today->toDateString(),
            'total_balance' => $totalBalance,
            'income_this_month' => $income,
            'expense_this_month' => $expense,
            'net_this_month' => bcsub($income, $expense, 4),
            'fixed_charges_this_month' => $charges,
            'reste_a_vivre' => $resteAVivre,
            'budget_alerts' => $budgetAlerts,
            'savings_total' => $savingsTotal,
            'savings_goals' => $goalsData,
            'accounts_count' => $accounts->count(),
        ];
    }

    /** Solde d'un compte : initial + (débits − crédits) via lignes comptables du foyer. */
    public function accountBalancePublic(Account $account): string
    {
        return $this->accountBalance($account);
    }

    private function accountBalance(Account $account): string
    {
        $sums = \Illuminate\Support\Facades\DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $account->household_id)
            ->where('journal_lines.account_code', $account->account_code)
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) AS total_debit, COALESCE(SUM(journal_lines.credit),0) AS total_credit')
            ->first();

        $net = $sums ? bcsub((string) $sums->total_debit, (string) $sums->total_credit, 4) : '0';

        return bcadd((string) $account->initial_balance, $net, 4);
    }
}