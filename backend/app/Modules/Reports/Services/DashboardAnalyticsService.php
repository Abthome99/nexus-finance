<?php

namespace App\Modules\Reports\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Savings\Models\SavingsContribution;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Analytique du Dashboard (centre de pilotage financier) — UNIQUEMENT des données RÉELLES
 * du foyer, jamais de montants inventés. Règles absolues du projet respectées :
 * - virements internes EXCLU des revenus/dépenses (ne fausse pas les statistiques) ;
 * - remboursements comptés côté revenus (convention du projet) ;
 * - montants en décimal bcmath (jamais de flottants) ;
 * - isolation foyer systématique (chaque requête filtrée par household_id) ;
 * - transactions soft-deleted exclues automatiquement (SoftDeletes) ;
 * - prévisions DISTINGUÉES des réalisations (bloc 'forecasts' marqué is_forecast).
 */
class DashboardAnalyticsService
{
    public function __construct(
        private readonly \App\Modules\Budgets\Services\BudgetTracker $budgetTracker,
        private readonly \App\Modules\Forecasts\Services\ForecastService $forecastService,
    ) {}

    /**
     * Payload complet du dashboard. Filtres optionnels : months (fenêtre glissante),
     * from/to (période personnalisée), account_id, category, type.
     *
     * @param  array{months?: int, from?: ?string, to?: ?string, account_id?: ?string, category?: ?string, type?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function analytics(Household $household, array $filters = []): array
    {
        $today = Carbon::today();

        // ---- Fenêtre temporelle : période personnalisée sinon N derniers mois ----
        $months = max(1, min(24, (int) ($filters['months'] ?? 6)));
        if (!empty($filters['from']) && !empty($filters['to'])) {
            $from = Carbon::parse($filters['from'])->startOfMonth();
            $to = Carbon::parse($filters['to'])->startOfMonth();
        } else {
            $from = $today->copy()->startOfMonth()->subMonths($months - 1);
            $to = $today->copy()->startOfMonth();
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->subMonths($months - 1), $today->copy()->startOfMonth()];
        }

        $periodStart = $from->toDateString();
        $periodEnd = $to->copy()->endOfMonth()->toDateString();

        // ---- Transactions de la période (virement exclu par construction) ----
        $txQuery = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense', 'remboursement'])
            ->whereBetween('entry_date', [$periodStart, $periodEnd]);

        if (!empty($filters['account_id'])) {
            $txQuery->where(function ($q) use ($filters): void {
                $q->where('account_id', $filters['account_id'])->orWhere('account_id_to', $filters['account_id']);
            });
        }
        if (!empty($filters['category'])) {
            $txQuery->where('category', $filters['category']);
        }
        if (!empty($filters['type'])) {
            $txQuery->where('type', $filters['type']);
        }

        $transactions = $txQuery->get()->groupBy(fn (Transaction $t): string => (string) $t->entry_date?->format('Y-m'));

        // ---- Série mensuelle revenus/dépenses/net + solde courant ----
        $monthly = [];
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m');
            $rows = $transactions->get($key, collect());

            $income = '0';
            $expense = '0';
            foreach ($rows as $tx) {
                if ($tx->type === 'revenu' || $tx->type === 'remboursement') {
                    $income = bcadd($income, (string) $tx->amount, 4);
                } else {
                    $expense = bcadd($expense, (string) $tx->amount, 4);
                }
            }

            $monthly[] = [
                'month' => $cursor->format('m/Y'),
                'month_key' => $key,
                'income' => $income,
                'expense' => $expense,
                'net' => bcsub($income, $expense, 4),
            ];
            $cursor->addMonth();
        }

        // ---- KPIs du mois courant + comparaison mois précédent (évolution) ----
        $currentKey = $today->format('Y-m');
        $prevKey = $today->copy()->subMonth()->format('Y-m');

        $currentMonth = $this->monthTotals($household, $currentKey, $filters);
        $previousMonth = $this->monthTotals($household, $prevKey, $filters);

        $totalBalance = $this->totalBalance($household);
        $savingsTotal = $this->savingsTotal($household);
        $txCountMonth = Transaction::where('household_id', $household->id)
            ->whereBetween('entry_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])
            ->count();

        $kpis = [
            'total_balance' => $totalBalance,
            'income_this_month' => $currentMonth['income'],
            'expense_this_month' => $currentMonth['expense'],
            'net_this_month' => bcsub($currentMonth['income'], $currentMonth['expense'], 4),
            'savings_capacity' => bcsub($currentMonth['income'], $currentMonth['expense'], 4), // capacité = revenus − dépenses
            'savings_total' => $savingsTotal,
            'transactions_count_month' => $txCountMonth,
            'previous' => [
                'income' => $previousMonth['income'],
                'expense' => $previousMonth['expense'],
                'net' => bcsub($previousMonth['income'], $previousMonth['expense'], 4),
            ],
            // Évolution en % (honnête : null si mois précédent vide — jamais de faux chiffre).
            'delta' => [
                'income' => $this->percentChange($previousMonth['income'], $currentMonth['income']),
                'expense' => $this->percentChange($previousMonth['expense'], $currentMonth['expense']),
                'net' => $this->percentChange(
                    bcsub($previousMonth['income'], $previousMonth['expense'], 4),
                    bcsub($currentMonth['income'], $currentMonth['expense'], 4),
                ),
            ],
        ];

        // ---- Répartition des dépenses par catégorie (camembert) + revenus par source ----
        $expenseByCategory = $this->breakdown($household, $periodStart, $periodEnd, 'depense', $filters);
        $incomeBySource = $this->incomeBreakdown($household, $periodStart, $periodEnd, $filters);

        // ---- Évolution du solde par compte (historique mensuel depuis les écritures) ----
        $balanceEvolution = $this->balanceEvolution($household, $from, $to, $filters);

        // ---- Progression de l'épargne dans le temps ----
        $savingsProgress = $this->savingsProgress($household, $from, $to);

        // ---- Suivi budgétaire (global + par catégorie) avec alertes ----
        $budgets = $this->budgetTracking($household, $today);

        // ---- Dernières transactions (consultation/modification via la rubrique Transactions) ----
        $recentTransactions = $this->recentTransactions($household, $filters);

        // ---- Alertes importantes (budgets, échéances, soldes faibles, anomalies) ----
        $alerts = $this->buildAlerts($household, $budgets, $today);

        // ---- Prévisions HONNÊTES (moyenne mobile + échéances réelles), distinguées du réel ----
        $forecasts = $this->forecastService->project($household);
        $forecasts['is_forecast'] = true; // marquage explicite : jamais confondu avec des réalisations

        return [
            'generated_at' => $today->toDateString(),
            'period' => ['from' => $periodStart, 'to' => $periodEnd, 'months' => count($monthly)],
            'kpis' => $kpis,
            'monthly' => $monthly,
            'expense_by_category' => $expenseByCategory,
            'income_by_source' => $incomeBySource,
            'balance_evolution' => $balanceEvolution,
            'savings_progress' => $savingsProgress,
            'budgets' => $budgets,
            'recent_transactions' => $recentTransactions,
            'alerts' => $alerts,
            'forecasts' => $forecasts,
        ];
    }

    /** Totaux revenus/dépenses d'un mois donné (mêmes règles : virement exclu). */
    private function monthTotals(Household $household, string $monthKey, array $filters): array
    {
        $start = Carbon::parse($monthKey . '-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $q = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense', 'remboursement'])
            ->whereBetween('entry_date', [$start->toDateString(), $end->toDateString()]);

        if (!empty($filters['account_id'])) {
            $q->where(function ($qq) use ($filters): void {
                $qq->where('account_id', $filters['account_id'])->orWhere('account_id_to', $filters['account_id']);
            });
        }
        if (!empty($filters['category'])) {
            $q->where('category', $filters['category']);
        }
        if (!empty($filters['type'])) {
            $q->where('type', $filters['type']);
        }

        $income = '0';
        $expense = '0';
        foreach ($q->get() as $tx) {
            if ($tx->type === 'revenu' || $tx->type === 'remboursement') {
                $income = bcadd($income, (string) $tx->amount, 4);
            } else {
                $expense = bcadd($expense, (string) $tx->amount, 4);
            }
        }

        return ['income' => $income, 'expense' => $expense];
    }

    /** Solde total du foyer : somme des soldes de compte (initial + débits − crédits). */
    private function totalBalance(Household $household): string
    {
        $total = '0';
        foreach (Account::where('household_id', $household->id)->get() as $account) {
            $total = bcadd($total, $this->accountBalance($account), 4);
        }
        return $total;
    }

    private function accountBalance(Account $account): string
    {
        $sums = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $account->household_id)
            ->where('journal_lines.account_code', $account->account_code)
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) AS total_debit, COALESCE(SUM(journal_lines.credit),0) AS total_credit')
            ->first();

        $net = $sums ? bcsub((string) $sums->total_debit, (string) $sums->total_credit, 4) : '0';

        return bcadd((string) $account->initial_balance, $net, 4);
    }

    private function savingsTotal(Household $household): string
    {
        $service = app(\App\Modules\Savings\Services\SavingsGoalService::class);
        $total = '0';
        foreach (\App\Modules\Savings\Models\SavingsGoal::where('household_id', $household->id)->where('status', 'active')->get() as $goal) {
            $total = bcadd($total, (string) $service->progress($goal)['balance'], 4);
        }
        return $total;
    }

    /** Évolution en % entre deux montants décimaux ; null si base vide (honnêteté). */
    private function percentChange(string $prev, string $curr): ?string
    {
        if (bccomp($prev, '0', 4) === 0) {
            return null; // pas de % calculable : jamais inventé
        }
        $pct = bcdiv(bcsub($curr, $prev, 4), $prev, 6) * 100;
        return number_format((float) $pct, 1, '.', '');
    }

    /** Répartition des dépenses par catégorie (top 10 + « Sans catégorie »), avec pourcentages. */
    private function breakdown(Household $household, string $from, string $to, string $type, array $filters): array
    {
        $q = Transaction::query()
            ->where('household_id', $household->id)
            ->where('type', $type)
            ->whereBetween('entry_date', [$from, $to]);
        if (!empty($filters['account_id'])) {
            $q->where(function ($qq) use ($filters): void {
                $qq->where('account_id', $filters['account_id'])->orWhere('account_id_to', $filters['account_id']);
            });
        }

        $byCat = [];
        $totalAll = '0';
        foreach ($q->get() as $tx) {
            $key = ($tx->category !== null && $tx->category !== '') ? $tx->category : 'Sans catégorie';
            $byCat[$key] = bcadd($byCat[$key] ?? '0', (string) $tx->amount, 4);
            $totalAll = bcadd($totalAll, (string) $tx->amount, 4);
        }
        arsort($byCat);

        $out = [];
        $rank = 0;
        foreach ($byCat as $name => $total) {
            if ($rank++ >= 10) break; // top 10 (section analyse détaillée)
            $out[] = [
                'category' => $name,
                'total' => $total,
                'percent' => $totalAll !== '0' ? number_format((float) bcdiv($total, $totalAll, 6) * 100, 1, '.', '') : '0.0',
            ];
        }
        return $out;
    }

    /** Répartition des revenus par source (catégorie), avec pourcentages. */
    private function incomeBreakdown(Household $household, string $from, string $to, array $filters): array
    {
        $q = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'remboursement'])
            ->whereBetween('entry_date', [$from, $to]);
        if (!empty($filters['account_id'])) {
            $q->where(function ($qq) use ($filters): void {
                $qq->where('account_id', $filters['account_id'])->orWhere('account_id_to', $filters['account_id']);
            });
        }

        $bySrc = [];
        $totalAll = '0';
        foreach ($q->get() as $tx) {
            $key = ($tx->category !== null && $tx->category !== '') ? $tx->category : 'Sans catégorie';
            $bySrc[$key] = bcadd($bySrc[$key] ?? '0', (string) $tx->amount, 4);
            $totalAll = bcadd($totalAll, (string) $tx->amount, 4);
        }
        arsort($bySrc);

        $out = [];
        foreach ($bySrc as $name => $total) {
            $out[] = [
                'category' => $name,
                'total' => $total,
                'percent' => $totalAll !== '0' ? number_format((float) bcdiv($total, $totalAll, 6) * 100, 1, '.', '') : '0.0',
            ];
        }
        return $out;
    }

    /**
     * Évolution du solde par compte mois par mois (historique mensuel réel depuis les
     * écritures comptables). Solde cumulé = initial + (débits − crédits) jusqu'à la fin du mois.
     */
    private function balanceEvolution(Household $household, Carbon $from, Carbon $to, array $filters): array
    {
        $accounts = Account::where('household_id', $household->id);
        if (!empty($filters['account_id'])) {
            $accounts->where('id', $filters['account_id']);
        }
        $accounts = $accounts->get();

        // Mouvements mensuels par code de compte (débits − crédits), via la date du journal.
        $movements = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $household->id)
            ->whereBetween('journals.entry_date', [$from->copy()->startOfMonth()->toDateString(), $to->copy()->endOfMonth()->toDateString()])
            ->selectRaw("TO_CHAR(journals.entry_date, 'YYYY-MM') AS month_key, journal_lines.account_code, COALESCE(SUM(journal_lines.debit),0) AS td, COALESCE(SUM(journal_lines.credit),0) AS tc")
            ->groupBy(DB::raw("TO_CHAR(journals.entry_date, 'YYYY-MM'), journal_lines.account_code"))
            ->get()
            ->groupBy('account_code');

        $series = [];
        foreach ($accounts as $account) {
            $running = (string) $account->initial_balance;
            $points = [];
            $cursor = $from->copy();
            while ($cursor->lte($to)) {
                $key = $cursor->format('Y-m');
                $rows = $movements->get($account->account_code, collect());
                foreach ($rows as $row) {
                    if ($row->month_key === $key) {
                        $running = bcadd($running, bcsub((string) $row->td, (string) $row->tc, 4), 4);
                    }
                }
                $points[] = ['month' => $cursor->format('m/Y'), 'balance' => $running];
                $cursor->addMonth();
            }
            $series[] = [
                'account_id' => $account->id,
                'name' => $account->name,
                'points' => $points,
            ];
        }

        return $series;
    }

    /** Progression de l'épargne : dépôts/retraits mensuels + cumul dans le temps. */
    private function savingsProgress(Household $household, Carbon $from, Carbon $to): array
    {
        $contributions = SavingsContribution::query()
            ->whereHas('goal', fn ($q) => $q->where('household_id', $household->id))
            ->whereBetween('contribution_date', [$from->copy()->startOfMonth()->toDateString(), $to->copy()->endOfMonth()->toDateString()])
            ->get()
            ->groupBy(fn (SavingsContribution $c): string => (string) $c->contribution_date?->format('Y-m'));

        $points = [];
        $cumulative = '0';
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m');
            $rows = $contributions->get($key, collect());

            $deposited = '0';
            $withdrawn = '0';
            foreach ($rows as $c) {
                if ($c->type === 'deposit') {
                    $deposited = bcadd($deposited, (string) $c->amount, 4);
                } else {
                    $withdrawn = bcadd($withdrawn, (string) $c->amount, 4);
                }
            }
            $cumulative = bcadd($cumulative, bcsub($deposited, $withdrawn, 4), 4);

            $points[] = [
                'month' => $cursor->format('m/Y'),
                'deposited' => $deposited,
                'withdrawn' => $withdrawn,
                'cumulative' => $cumulative,
            ];
            $cursor->addMonth();
        }

        return $points;
    }

    /** Suivi budgétaire du mois courant : budgets + consommation réelle + alertes (BudgetTracker). */
    private function budgetTracking(Household $household, Carbon $today): array
    {
        $start = $today->copy()->startOfMonth();
        $end = $today->copy()->endOfMonth();

        return Budget::where('household_id', $household->id)
            ->whereBetween('period_start', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->map(fn (Budget $b) => $this->budgetTracker->track($b))
            ->values()
            ->all();
    }

    /** Dernières transactions du foyer (récentes d'abord), avec nom du compte pour l'affichage. */
    private function recentTransactions(Household $household, array $filters): array
    {
        $q = Transaction::query()
            ->where('household_id', $household->id)
            ->orderBy('entry_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->limit(12);

        if (!empty($filters['type'])) {
            $q->where('type', $filters['type']);
        }
        if (!empty($filters['category'])) {
            $q->where('category', $filters['category']);
        }

        $accountNames = Account::where('household_id', $household->id)->pluck('name', 'id');

        return $q->get()->map(function (Transaction $tx) use ($accountNames): array {
            return [
                'id' => $tx->id,
                'entry_date' => $tx->entry_date?->format('Y-m-d'),
                'description' => $tx->description,
                'category' => $tx->category,
                'type' => $tx->type,
                'amount' => (string) $tx->amount,
                'account_name' => $tx->account_id ? ($accountNames[$tx->account_id] ?? null) : null,
                'source' => $tx->source,
            ];
        })->values()->all();
    }

    /**
     * Alertes importantes : budgets dépassés/Proches, échéances d'abonnements à venir,
     * comptes au solde nul/négatif, hausse inhabituelle des dépenses (heuristic honnête).
     */
    private function buildAlerts(Household $household, array $budgets, Carbon $today): array
    {
        $alerts = [];

        // 1) Budgets : dépassement + seuils.
        foreach ($budgets as $b) {
            if ($b['alert'] === null) {
                continue;
            }
            $severity = $b['alert'] === 'depassé' ? 'danger' : 'warning';
            $alerts[] = [
                'type' => 'budget',
                'severity' => $severity,
                'title' => $b['name'],
                'message' => $b['alert'] === 'depassé'
                    ? 'Budget dépassé (' . $b['percent'] . ' % consommé).'
                    : 'Budget proche de la limite (' . $b['percent'] . ' %).',
            ];
        }

        // 2) Échéances d'abonnements planned/overdue dans les 30 prochains jours (calendrier réel).
        $horizon = $today->copy()->addDays(30)->toDateString();
        $occurrences = SubscriptionOccurrence::whereHas('subscription', fn ($q) => $q
                ->where('household_id', $household->id)->where('status', 'active'))
            ->whereIn('status', ['planned', 'overdue'])
            ->whereBetween('due_date', [$today->toDateString(), $horizon])
            ->get();
        foreach ($occurrences as $occ) {
            $alerts[] = [
                'type' => 'echeance',
                'severity' => $occ->status === 'overdue' ? 'danger' : 'info',
                'title' => $occ->subscription?->name ?? 'Abonnement',
                'message' => 'Prélèvement de ' . number_format((float) $occ->amount, 2, '.', ' ') . ' € le ' . $occ->due_date?->format('d/m/Y') . '.',
            ];
        }

        // 3) Comptes au solde nul ou négatif (fait constaté, jamais inventé).
        foreach (Account::where('household_id', $household->id)->get() as $account) {
            if (bccomp($this->accountBalance($account), '0', 4) <= 0) {
                $alerts[] = [
                    'type' => 'solde_faible',
                    'severity' => 'warning',
                    'title' => $account->name,
                    'message' => 'Solde nul ou négatif (' . number_format((float) $this->accountBalance($account), 2, '.', ' ') . ' €).',
                ];
            }
        }

        // 4) Hausse inhabituelle des dépenses du mois vs mois précédent (heuristic : +50 % et +50 € absolus).
        $prevKey = $today->copy()->subMonth()->format('Y-m');
        $curr = $this->monthTotals($household, $today->format('Y-m'), []);
        $prev = $this->monthTotals($household, $prevKey, []);
        if (bccomp($prev['expense'], '0', 4) > 0 && bccomp($curr['expense'], $prev['expense'], 4) > 0) {
            $increase = bcsub($curr['expense'], $prev['expense'], 4);
            $ratio = bcdiv($increase, $prev['expense'], 4);
            if (bccomp($ratio, '0.5', 4) > 0 && bccomp($increase, '50', 4) > 0) {
                $alerts[] = [
                    'type' => 'hausse_depenses',
                    'severity' => 'warning',
                    'title' => 'Dépenses en hausse',
                    'message' => 'Dépenses du mois en hausse de ' . number_format((float) bcdiv($ratio, '1', 4) * 100, 0, '.', '') .' % par rapport au mois précédent.',
                ];
            }
        }

        return $alerts;
    }
}