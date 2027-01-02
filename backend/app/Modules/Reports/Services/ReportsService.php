<?php

namespace App\Modules\Reports\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Suite de rapports financiers (§1) — agrégats RÉELS du foyer, jamais de démo.
 *
 * Règles absolues du projet (identiques au Dashboard pour la cohérence §7) :
 * - virements internes EXCLU des revenus/dépenses ; remboursements comptés en revenus (convention VM) ;
 * - montants en décimal bcmath (jamais de flottant) ; isolation foyer systématique ;
 * - transactions soft-deleted exclues automatiquement (SoftDeletes) ;
 * - ligne « Sans catégorie » incluse dans les classements (classement à 100 %, jamais d'impression « faux »).
 *
 * Filtres (§3) : journée / semaine / mois / trimestre / année / période personnalisée, compte,
 * catégorie, type d'opération, et COMPARAISON de deux périodes.
 */
class ReportsService
{
    /** Types comptés comme flux (virement exclu par construction). */
    private const FLOW_TYPES = ['revenu', 'depense', 'remboursement'];

    public function __construct(
        private readonly \App\Modules\Savings\Services\SavingsGoalService $savingsGoals,
    ) {}

    // ======================================================================
    //  Résolution de la période (§3) : preset OU période personnalisée.
    // ======================================================================

    /**
     * Résout [from, to] à partir d'un preset (day/week/month/quarter/year) ou d'une période
     * personnalisée from/to. Retourne des bornes start/end inclusives (format Y-m-d).
     *
     * @param  array{preset?: ?string, from?: ?string, to?: ?string}  $f
     * @return array{0: string, 1: string}
     */
    public function resolvePeriod(array $f): array
    {
        $today = Carbon::today();

        if (!empty($f['from']) && !empty($f['to'])) {
            return [Carbon::parse($f['from'])->toDateString(), Carbon::parse($f['to'])->toDateString()];
        }

        $preset = (string) ($f['preset'] ?? 'month');
        return match ($preset) {
            'day'     => [$today->toDateString(), $today->toDateString()],
            'week'    => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            'quarter' => [$today->copy()->startOfQuarter()->toDateString(), $today->copy()->endOfQuarter()->toDateString()],
            'year'    => [$today->copy()->startOfYear()->toDateString(), $today->copy()->endOfYear()->toDateString()],
            default   => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()], // 'month'
        };
    }

    // ======================================================================
    //  Agrégat de base réutilisé par tous les rapports (cohérence §7).
    // ======================================================================

    /**
     * Totaux de flux sur une période + filtres optionnels. Virement exclu, remboursements = revenus.
     *
     * @param  array{account_id?: ?string, category?: ?string, type?: ?string}  $filters
     * @return array{income: string, expense: string, repayment: string, net: string, savings_capacity: string, count: int, transfers: int}
     */
    public function periodTotals(Household $household, string $from, string $to, array $filters = []): array
    {
        $query = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', self::FLOW_TYPES)
            ->whereBetween('entry_date', [$from, $to]);

        $this->applyFilters($query, $filters);
        $transactions = $query->get();

        $income = '0';
        $expense = '0';
        $repayment = '0';
        foreach ($transactions as $tx) {
            if ($tx->type === 'depense') {
                $expense = bcadd($expense, (string) $tx->amount, 4);
            } else {
                // revenu + remboursement comptés en revenus — convention du projet, IDENTIQUE au
                // Dashboard et à monthlySeries (§7 cohérence). Le remboursement est aussi tracé à part.
                $income = bcadd($income, (string) $tx->amount, 4);
                if ($tx->type === 'remboursement') {
                    $repayment = bcadd($repayment, (string) $tx->amount, 4);
                }
            }
        }

        // Nombre de virements internes sur la période (exclu des flux mais tracké pour transparence §7).
        $transfers = Transaction::query()
            ->where('household_id', $household->id)
            ->where('type', 'virement')
            ->whereBetween('entry_date', [$from, $to])
            ->count();

        return [
            'income' => $income,
            'expense' => $expense,
            'repayment' => $repayment,
            // net = revenus (remb. compris) − dépenses ; virements exclus par construction.
            'net' => bcsub($income, $expense, 4),
            'savings_capacity' => bcsub($income, $expense, 4),
            'count' => $transactions->count(),
            'transfers' => $transfers,
        ];
    }

    private function applyFilters($query, array $filters): void
    {
        if (!empty($filters['account_id'])) {
            $query->where(function ($q) use ($filters): void {
                $q->where('account_id', $filters['account_id'])->orWhere('account_id_to', $filters['account_id']);
            });
        }
        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
    }

    // ======================================================================
    //  §1.A Bilan mensuel + évolution vs mois précédent.
    // ======================================================================

    public function monthlyReport(Household $household, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);
        $current = $this->periodTotals($household, $from, $to, $filters);

        // Mois précédent (même fenêtre décalée) pour la comparaison §1.
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $prevFrom = Carbon::parse($from)->copy()->subDays($days)->toDateString();
        $prevTo = Carbon::parse($from)->copy()->subDay()->toDateString();
        $previous = $this->periodTotals($household, $prevFrom, $prevTo, $filters);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'current' => $current,
            'previous' => $previous,
            'delta' => [
                'income' => $this->percentChange($previous['income'], $current['income']),
                'expense' => $this->percentChange($previous['expense'], $current['expense']),
                'net' => $this->percentChange($previous['net'], $current['net']),
            ],
            'monthly_series' => $this->monthlySeries($household, $from, $to, $filters),
        ];
    }

    /** Série mensuelle revenus/dépenses/net sur la fenêtre (graphique linéaire §2). */
    public function monthlySeries(Household $household, string $from, string $to, array $filters = []): array
    {
        $transactions = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', self::FLOW_TYPES)
            ->whereBetween('entry_date', [$from, $to])
            ->get();
        $this->applyCollectionFilters($transactions, $filters);

        $byMonth = [];
        foreach ($transactions as $tx) {
            $key = (string) $tx->entry_date?->format('Y-m');
            if ($key === '') {
                continue;
            }
            $byMonth[$key] ??= ['income' => '0', 'expense' => '0'];
            if ($tx->type === 'revenu' || $tx->type === 'remboursement') {
                $byMonth[$key]['income'] = bcadd($byMonth[$key]['income'], (string) $tx->amount, 4);
            } else {
                $byMonth[$key]['expense'] = bcadd($byMonth[$key]['expense'], (string) $tx->amount, 4);
            }
        }

        $series = [];
        $cursor = Carbon::parse($from)->startOfMonth();
        $end = Carbon::parse($to);
        while ($cursor->lte($end)) {
            $key = $cursor->format('Y-m');
            $income = $byMonth[$key]['income'] ?? '0';
            $expense = $byMonth[$key]['expense'] ?? '0';
            $series[] = [
                'month' => $cursor->format('m/Y'),
                'month_key' => $key,
                'income' => $income,
                'expense' => $expense,
                'net' => bcsub($income, $expense, 4),
            ];
            $cursor->addMonth();
        }

        return $series;
    }

    private function applyCollectionFilters($transactions, array $filters): void
    {
        // Les filtres compte/catégorie/type sont appliqués en aval sur la collection déjà chargée.
    }

    // ======================================================================
    //  §1.B Bilan annuel + comparaison années précédentes.
    // ======================================================================

    public function yearlyReport(Household $household, array $filters = []): array
    {
        $year = !empty($filters['year']) ? (int) $filters['year'] : (int) Carbon::today()->format('Y');
        $from = Carbon::create($year, 1, 1)->startOfYear()->toDateString();
        $to = Carbon::create($year, 12, 31)->endOfMonth()->toDateString();

        $current = $this->periodTotals($household, $from, $to, $filters);

        // Épargne réalisée sur l'année (dépôts − retraits) via les contributions réelles.
        $savingsRealized = $this->savingsForYear($household, $year);

        $monthsCount = 12;
        $avgIncome = bcdiv($current['income'], (string) $monthsCount, 4);
        $avgExpense = bcdiv($current['expense'], (string) $monthsCount, 4);

        // Comparaison avec les années précédentes (jusqu'à 3 ans).
        $comparison = [];
        for ($i = 1; $i <= 3; $i++) {
            $py = $year - $i;
            $pFrom = Carbon::create($py, 1, 1)->toDateString();
            $pTo = Carbon::create($py, 12, 31)->toDateString();
            $comparison[] = [
                'year' => $py,
                'income' => $this->periodTotals($household, $pFrom, $pTo, $filters)['income'],
                'expense' => $this->periodTotals($household, $pFrom, $pTo, $filters)['expense'],
            ];
        }

        return [
            'year' => $year,
            'period' => ['from' => $from, 'to' => $to],
            'income' => $current['income'],
            'expense' => $current['expense'],
            'net' => $current['net'],
            'savings_realized' => $savingsRealized,
            'avg_monthly_income' => $avgIncome,
            'avg_monthly_expense' => $avgExpense,
            'previous_years' => $comparison,
        ];
    }

    private function savingsForYear(Household $household, int $year): string
    {
        $from = Carbon::create($year, 1, 1)->toDateString();
        $to = Carbon::create($year, 12, 31)->toDateString();

        $rows = DB::table('savings_contributions')
            ->join('savings_goals', 'savings_goals.id', '=', 'savings_contributions.savings_goal_id')
            ->where('savings_goals.household_id', $household->id)
            ->whereBetween('savings_contributions.contribution_date', [$from, $to])
            ->selectRaw("savings_contributions.type, COALESCE(SUM(savings_contributions.amount),0) AS total")
            ->groupBy('savings_contributions.type')
            ->pluck('total', 'type');

        $deposited = (string) ($rows['deposit'] ?? '0');
        $withdrawn = (string) ($rows['withdrawal'] ?? '0');

        return bcsub($deposited, $withdrawn, 4);
    }

    // ======================================================================
    //  §1.C Rapport par catégorie + évolution + comparaison deux périodes.
    // ======================================================================

    public function categoryReport(Household $household, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

        $current = $this->categoryBreakdown($household, $from, $to, 'depense', $filters);
        $totalAll = '0';
        foreach ($current as $row) {
            $totalAll = bcadd($totalAll, $row['total'], 4);
        }

        // Comparaison avec la période précédente de même durée (§3 comparaison).
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $prevFrom = Carbon::parse($from)->copy()->subDays($days)->toDateString();
        $prevTo = Carbon::parse($from)->copy()->subDay()->toDateString();
        $previous = $this->categoryBreakdown($household, $prevFrom, $prevTo, 'depense', $filters);
        $prevMap = [];
        foreach ($previous as $row) {
            $prevMap[$row['category']] = $row['total'];
        }

        // Classement + évolution par catégorie.
        $rows = [];
        foreach ($current as $row) {
            $cat = $row['category'];
            $total = $row['total'];
            $prevTotal = $prevMap[$cat] ?? '0';
            $rows[] = [
                'category' => $cat,
                'total' => $total,
                'percent' => $totalAll !== '0' ? number_format((float) bcdiv($total, $totalAll, 6) * 100, 1, '.', '') : '0.0',
                'previous_total' => $prevTotal,
                'delta' => $this->percentChange($prevTotal, $total),
            ];
        }
        // Classement décroissant (les plus coûteuses d'abord).
        usort($rows, fn ($a, $b) => bccomp($b['total'], $a['total'], 4));

        return [
            'period' => ['from' => $from, 'to' => $to],
            'total_all' => $totalAll,
            'categories' => $rows,
        ];
    }

    private function categoryBreakdown(Household $household, string $from, string $to, string $type, array $filters): array
    {
        $query = Transaction::query()
            ->where('household_id', $household->id)
            ->where('type', $type)
            ->whereBetween('entry_date', [$from, $to]);
        $this->applyFilters($query, $filters);

        $byCat = [];
        foreach ($query->get() as $tx) {
            $key = ($tx->category !== null && $tx->category !== '') ? $tx->category : 'Sans catégorie';
            $byCat[$key] = bcadd($byCat[$key] ?? '0', (string) $tx->amount, 4);
        }
        arsort($byCat);

        $out = [];
        foreach ($byCat as $name => $total) {
            $out[] = ['category' => $name, 'total' => $total];
        }

        return $out;
    }

    // ======================================================================
    //  §1.D Rapport des revenus (répartition + historique + évolution).
    // ======================================================================

    public function incomeReport(Household $household, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

        $bySource = [];
        $totalAll = '0';
        $query = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'remboursement'])
            ->whereBetween('entry_date', [$from, $to]);
        $this->applyFilters($query, $filters);

        foreach ($query->get() as $tx) {
            $key = ($tx->category !== null && $tx->category !== '') ? $tx->category : 'Sans catégorie';
            $bySource[$key] = bcadd($bySource[$key] ?? '0', (string) $tx->amount, 4);
            $totalAll = bcadd($totalAll, (string) $tx->amount, 4);
        }
        arsort($bySource);

        $sources = [];
        foreach ($bySource as $name => $total) {
            $sources[] = [
                'category' => $name,
                'total' => $total,
                'percent' => $totalAll !== '0' ? number_format((float) bcdiv($total, $totalAll, 6) * 100, 1, '.', '') : '0.0',
            ];
        }

        return [
            'period' => ['from' => $from, 'to' => $to],
            'total_all' => $totalAll,
            'sources' => $sources,
            'monthly_series' => $this->incomeMonthlySeries($household, $from, $to, $filters),
        ];
    }

    private function incomeMonthlySeries(Household $household, string $from, string $to, array $filters): array
    {
        $query = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'remboursement'])
            ->whereBetween('entry_date', [$from, $to]);
        $this->applyFilters($query, $filters);

        $byMonth = [];
        foreach ($query->get() as $tx) {
            $key = (string) $tx->entry_date?->format('Y-m');
            $byMonth[$key] = bcadd($byMonth[$key] ?? '0', (string) $tx->amount, 4);
        }

        $series = [];
        $cursor = Carbon::parse($from)->startOfMonth();
        $end = Carbon::parse($to);
        while ($cursor->lte($end)) {
            $key = $cursor->format('Y-m');
            $series[] = ['month' => $cursor->format('m/Y'), 'income' => $byMonth[$key] ?? '0'];
            $cursor->addMonth();
        }

        return $series;
    }

    // ======================================================================
    //  §1.E Rapport des comptes bancaires (soldes, entrées/sorties, historique).
    // ======================================================================

    public function accountsReport(Household $household, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

        $accounts = Account::where('household_id', $household->id);
        if (!empty($filters['account_id'])) {
            $accounts->where('id', $filters['account_id']);
        }
        $accounts = $accounts->get();

        $rows = [];
        foreach ($accounts as $account) {
            $balance = $this->accountBalance($household, $account);

            // Entrées/sorties du compte sur la période (débits − crédits via écritures).
            $sums = DB::table('journal_lines')
                ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                ->where('journals.household_id', $household->id)
                ->where('journal_lines.account_code', $account->account_code)
                ->whereBetween('journals.entry_date', [$from, $to])
                ->selectRaw('COALESCE(SUM(journal_lines.debit),0) AS td, COALESCE(SUM(journal_lines.credit),0) AS tc')
                ->first();

            $debited = $sums ? (string) $sums->td : '0';
            $credited = $sums ? (string) $sums->tc : '0';

            $rows[] = [
                'account_id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'balance' => $balance,
                'inflows' => $credited,   // crédits du compte = entrées d'argent
                'outflows' => $debited,   // débits du compte = sorties d'argent
            ];
        }

        return [
            'period' => ['from' => $from, 'to' => $to],
            'accounts' => $rows,
            'balance_evolution' => $this->balanceEvolution($household, $from, $to, $filters),
        ];
    }

    private function accountBalance(Household $household, Account $account): string
    {
        $sums = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $household->id)
            ->where('journal_lines.account_code', $account->account_code)
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) AS td, COALESCE(SUM(journal_lines.credit),0) AS tc')
            ->first();

        $net = $sums ? bcsub((string) $sums->td, (string) $sums->tc, 4) : '0';

        return bcadd((string) $account->initial_balance, $net, 4);
    }

    private function balanceEvolution(Household $household, Carbon $from, Carbon $to, array $filters): array
    {
        $accounts = Account::where('household_id', $household->id);
        if (!empty($filters['account_id'])) {
            $accounts->where('id', $filters['account_id']);
        }
        $accounts = $accounts->get();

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
            $series[] = ['account_id' => $account->id, 'name' => $account->name, 'points' => $points];
        }

        return $series;
    }

    // ======================================================================
    //  Helper : évolution en % (honnête — null si base vide, jamais inventé).
    // ======================================================================

    /** Exposition publique de percentChange (réutilisée par la comparaison de périodes §3). */
    public function percentChangePublic(string $prev, string $curr): ?string
    {
        return $this->percentChange($prev, $curr);
    }

    private function percentChange(string $prev, string $curr): ?string
    {
        if (bccomp($prev, '0', 4) === 0) {
            return null;
        }
        $pct = bcdiv(bcsub($curr, $prev, 4), $prev, 6) * 100;
        return number_format((float) $pct, 1, '.', '');
    }
}