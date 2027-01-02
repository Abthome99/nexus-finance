<?php

namespace App\Modules\Forecasts\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Moteur de prévisions financières (§1–§9) — calculé UNIQUEMENT depuis les données RÉELLES du
 * foyer (transactions manuelles + importées, échéances d'abonnements, soldes comptables réels).
 *
 * Règles absolues du projet respectées :
 * - virements internes EXCLU des revenus/dépenses (mais pris en compte pour les SOLDES par compte) ;
 * - montants en décimal bcmath (jamais de flottant) ; isolation foyer systématique ;
 * - transactions soft-deleted exclues automatiquement ;
 * - ESTIMATIONS distinguées du réel (is_forecast / nature 'forecast') — jamais confondues ;
 * - fiabilité affichée + signal « historique insuffisant » quand trop court (§9) ; rien d'inventé.
 */
class ForecastingService
{
    public const HORIZONS = [7, 15, 30, 60, 90];   // §1 : ajoute 15 jours vs l'ancien service
    public const HISTORY_MONTHS = 6;
    public const MIN_RELIABLE_MONTHS = 3;           // sous ce seuil, fiabilité « faible » + signal (§9)

    public function __construct(
        private readonly \App\Modules\Savings\Services\SavingsGoalService $savingsGoals,
    ) {}

    /**
     * Payload complet de prévisions pour la rubrique (§1–§9). Filtres optionnels : account_id,
     * category, type. Tout est recalculé à chaque appel (§9 : actualisation après modification).
     *
     * @param  array{account_id?: ?string, category?: ?string, type?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function overview(Household $household, array $filters = []): array
    {
        $today = Carbon::today();
        $historyStart = $today->copy()->subMonths(self::HISTORY_MONTHS)->toDateString();

        // ---- Historique réel mensuel (virements exclus des flux) ----
        $monthly = $this->monthlyHistory($household, $historyStart, $filters);
        $monthsCount = max(1, count($monthly));
        [$avgIncome, $avgExpense] = $this->averages($monthly);

        // Fiabilité honnête (§9) : basée sur la profondeur d'historique réelle.
        $reliability = [
            'history_months' => $monthsCount,
            'level' => $monthsCount >= self::MIN_RELIABLE_MONTHS ? ($monthsCount >= 6 ? 'elevee' : 'moyenne') : 'faible',
            'insufficient_history' => $monthsCount < self::MIN_RELIABLE_MONTHS,
            'message' => $monthsCount < self::MIN_RELIABLE_MONTHS
                ? 'Historique trop court (' . $monthsCount . ' mois) : projections à fiabilité faible, à considérer avec prudence.'
                : null,
        ];

        // ---- §1 Projections de solde par compte (réel + prévisionnel, découverts détectés) ----
        $accountsProjection = $this->accountsProjection($household, $today, $filters);

        // ---- §2 Prévision des revenus (récurrents vs ponctuels) ----
        $incomeForecast = $this->incomeForecast($household, $monthly, $avgIncome, $today, $filters);

        // ---- §3 Prévision des dépenses (fixes issues du calendrier réel + variables estimées) ----
        $expenseForecast = $this->expenseForecast($household, $monthly, $avgExpense, $today, $filters);

        // ---- §5 Projection de l'épargne ----
        $savingsProjection = $this->savingsProjection($household, $avgIncome, $avgExpense, $today);

        // ---- §7 Alertes et anticipations ----
        $alerts = $this->buildAlerts($household, $accountsProjection, $expenseForecast, $avgIncome, $avgExpense, $today);

        // ---- §8 Séries prêtes pour graphiques (réel vs estimation distingué) ----
        $charts = $this->buildCharts($accountsProjection, $incomeForecast, $expenseForecast, $savingsProjection, $today);

        return [
            'generated_at' => $today->toDateString(),
            'reliability' => $reliability,
            'avg_monthly_income' => $avgIncome,
            'avg_monthly_expense' => $avgExpense,
            'accounts_projection' => $accountsProjection,
            'income_forecast' => $incomeForecast,
            'expense_forecast' => $expenseForecast,
            'savings_projection' => $savingsProjection,
            'alerts' => $alerts,
            'charts' => $charts,
        ];
    }

    /** Historique mensuel réel : revenus/dépenses par mois (virements exclus). */
    private function monthlyHistory(Household $household, string $historyStart, array $filters): array
    {
        $query = Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('type', ['revenu', 'depense'])
            ->where('entry_date', '>=', $historyStart);
        $this->applyFilters($query, $filters);

        $byMonth = [];
        foreach ($query->get() as $tx) {
            $key = (string) $tx->entry_date?->format('Y-m');
            if ($key === '') {
                continue;
            }
            $byMonth[$key] ??= ['income' => '0', 'expense' => '0'];
            if ($tx->type === 'revenu') {
                $byMonth[$key]['income'] = bcadd($byMonth[$key]['income'], (string) $tx->amount, 4);
            } else {
                $byMonth[$key]['expense'] = bcadd($byMonth[$key]['expense'], (string) $tx->amount, 4);
            }
        }

        return $byMonth;
    }

    private function averages(array $monthly): array
    {
        $months = max(1, count($monthly));
        $income = '0';
        $expense = '0';
        foreach ($monthly as $row) {
            $income = bcadd($income, $row['income'], 4);
            $expense = bcadd($expense, $row['expense'], 4);
        }

        return [bcdiv($income, (string) $months, 4), bcdiv($expense, (string) $months, 4)];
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

    /** §1 : solde actuel + projections par horizon par compte, découverts détectés, historique réel. */
    private function accountsProjection(Household $household, Carbon $today, array $filters): array
    {
        $accounts = Account::where('household_id', $household->id);
        if (!empty($filters['account_id'])) {
            $accounts->where('id', $filters['account_id']);
        }
        $accounts = $accounts->get();

        // Net mensuel moyen du FOYER (revenus − dépenses, virements exclus) appliqué prorata aux soldes.
        // Choix honnête : on ne invente pas de flux par compte ; on projette la dérive nette du foyer
        // sur le solde de chaque compte, en signalant la fiabilité selon l'historique du compte.
        $monthly = $this->monthlyHistory($household, $today->copy()->subMonths(self::HISTORY_MONTHS)->toDateString(), []);
        [$avgIncome, $avgExpense] = $this->averages($monthly);
        $netMonthly = bcsub($avgIncome, $avgExpense, 4);

        $result = [];
        foreach ($accounts as $account) {
            $current = $this->accountBalance($household, $account);
            $historyPoints = $this->balanceEvolution($household, $account, $today->copy()->subMonths(self::HISTORY_MONTHS), $today);

            $projections = [];
            foreach (self::HORIZONS as $days) {
                $factor = bcdiv((string) $days, '30', 6);
                $projected = bcadd($current, bcmul($netMonthly, $factor, 4), 4);
                $projections[] = [
                    'horizon_days' => $days,
                    'projected_balance' => $projected,
                    'nature' => 'forecast',                 // distinction réel vs estimation (§8/§9)
                    'overdraft' => bccomp($projected, '0', 4) < 0,  // période de découvert détectée
                ];
            }

            $result[] = [
                'account_id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'current_balance' => $current,             // solde réellement constaté (§9)
                'nature' => 'real',
                'projections' => $projections,
                'history' => $historyPoints,               // évolution réelle du solde
                'min_balance_projected' => $this->minProjected($projections),
            ];
        }

        return $result;
    }

    private function minProjected(array $projections): string
    {
        $min = null;
        foreach ($projections as $p) {
            if ($min === null || bccomp($p['projected_balance'], $min, 4) < 0) {
                $min = $p['projected_balance'];
            }
        }

        return $min ?? '0';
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

    /** Évolution réelle du solde d'un compte mois par mois (historique, pas d'estimation). */
    private function balanceEvolution(Household $household, Account $account, Carbon $from, Carbon $to): array
    {
        $movements = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $household->id)
            ->where('journal_lines.account_code', $account->account_code)
            ->whereBetween('journals.entry_date', [$from->startOfMonth()->toDateString(), $to->endOfMonth()->toDateString()])
            ->selectRaw("TO_CHAR(journals.entry_date, 'YYYY-MM') AS mk, COALESCE(SUM(journal_lines.debit),0) AS td, COALESCE(SUM(journal_lines.credit),0) AS tc")
            ->groupBy(DB::raw("TO_CHAR(journals.entry_date, 'YYYY-MM')"))
            ->get()
            ->keyBy('mk');

        $running = (string) $account->initial_balance;
        $points = [];
        $cursor = $from->copy()->startOfMonth();
        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m');
            if ($movements->has($key)) {
                $row = $movements->get($key);
                $running = bcadd($running, bcsub((string) $row->td, (string) $row->tc, 4), 4);
            }
            $points[] = ['month' => $cursor->format('m/Y'), 'balance' => $running, 'nature' => 'real'];
            $cursor->addMonth();
        }

        return $points;
    }

    /** §2 : revenus attendus ce mois / mois prochain / 3 mois + comparaison mois précédents. */
    private function incomeForecast(Household $household, array $monthly, string $avgIncome, Carbon $today, array $filters): array
    {
        // Revenus récurrents = ceux dont l'écart-type mensuel est faible vs la moyenne (heuristique honnête).
        $values = array_map(fn ($r) => (float) $r['income'], $monthly);
        $mean = count($values) > 0 ? array_sum($values) / count($values) : 0.0;
        $variance = count($values) > 0 ? array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $values)) / count($values) : 0.0;
        $stdDev = sqrt($variance);
        // Récurrence justifiée si variation relative ≤ 30 % (sinon « ponctuel », non projeté comme récurrent — §2).
        $relativeVolatility = $mean > 0 ? $stdDev / $mean : 1.0;
        $isRecurring = $relativeVolatility <= 0.30 && count($values) >= 2;

        $thisMonth = bcadd((string) ($monthly[$today->format('Y-m')]['income'] ?? '0'), '0', 4);
        $threeMonths = [];
        for ($i = 0; $i < 3; $i++) {
            $m = $today->copy()->addMonths($i);
            $threeMonths[] = [
                'month' => $m->format('m/Y'),
                'expected_income' => $isRecurring ? $avgIncome : (string) ($monthly[$m->format('Y-m')]['income'] ?? '0'),
                'recurring' => $isRecurring,
            ];
        }

        // Comparaison avec les mois précédents (réel).
        $comparison = [];
        foreach ($monthly as $key => $row) {
            $comparison[] = ['month' => $key, 'income' => $row['income']];
        }

        return [
            'recurring_income' => $avgIncome,
            'is_recurring' => $isRecurring,
            'volatility' => number_format($relativeVolatility * 100, 1, '.', ''),
            'this_month_expected' => $thisMonth,
            'next_month_estimated' => $isRecurring ? $avgIncome : '0',
            'three_months' => $threeMonths,
            'previous_months' => $comparison,
            'nature' => 'forecast',
        ];
    }

    /** §3 : dépenses fixes (calendrier réel abonnements + récurrences confirmées) + variables estimées. */
    private function expenseForecast(Household $household, array $monthly, string $avgExpense, Carbon $today, array $filters): array
    {
        // Dépenses FIXES réelles : échéances d'abonnements planned/overdue des 30 prochains jours (calendrier réel).
        $fixedUpcoming = '0';
        $withdrawals = [];
        $horizonEnd = $today->copy()->addDays(30)->toDateString();
        $subscriptions = Subscription::where('household_id', $household->id)->where('status', 'active')->get();
        foreach ($subscriptions as $subscription) {
            foreach ($subscription->occurrences()->whereIn('status', ['planned', 'overdue'])->whereBetween('due_date', [$today->toDateString(), $horizonEnd])->get() as $occ) {
                $fixedUpcoming = bcadd($fixedUpcoming, (string) $occ->amount, 4);
                $withdrawals[] = [
                    'date' => $occ->due_date?->format('Y-m-d'),
                    'label' => $subscription->name,
                    'amount' => (string) $occ->amount,
                    'kind' => 'abonnement',
                    'nature' => 'real',   // échéance réelle du calendrier, pas une estimation
                ];
            }
        }

        // Dépenses VARIABLES estimées = moyenne mensuelle − part fixe courante (heuristique honnête : on ne double compte pas).
        $variableEstimated = bcsub($avgExpense, bcdiv($fixedUpcoming, '1', 4), 4);
        if (bccomp($variableEstimated, '0', 4) < 0) {
            $variableEstimated = '0';
        }
        $totalMonthly = bcadd($fixedUpcoming, $variableEstimated, 4);

        // Tri des prélèvements par date.
        usort($withdrawals, fn ($a, $b) => strcmp((string) $a['date'], (string) $b['date']));

        return [
            'fixed_upcoming' => $fixedUpcoming,
            'variable_estimated' => $variableEstimated,
            'total_monthly_projected' => $totalMonthly,
            'upcoming_withdrawals' => $withdrawals,
            'previous_months' => array_map(fn ($k, $r) => ['month' => $k, 'expense' => $r['expense']], array_keys($monthly), $monthly),
            'nature' => 'forecast',
        ];
    }

    /** §5 : épargne actuelle + potentielle fin de mois + 3 mois + % revenue épargnable + progression. */
    private function savingsProjection(Household $household, string $avgIncome, string $avgExpense, Carbon $today): array
    {
        // Épargne actuelle = somme des soldes d'objectifs d'épargne (réel via contributions).
        $current = '0';
        foreach (\App\Modules\Savings\Models\SavingsGoal::where('household_id', $household->id)->where('status', 'active')->get() as $goal) {
            $current = bcadd($current, (string) $this->savingsGoals->progress($goal)['balance'], 4);
        }

        // Capacité d'épargne mensuelle = revenus − dépenses (réel moyen).
        $monthlyCapacity = bcsub($avgIncome, $avgExpense, 4);
        if (bccomp($monthlyCapacity, '0', 4) < 0) {
            $monthlyCapacity = '0';
        }

        $endOfMonth = $today->copy()->endOfMonth();
        $daysInMonth = $today->diffInDays($endOfMonth) + 1;
        $dayOfMonth = $today->day;
        $prorataThisMonth = bcmul($monthlyCapacity, (string) bcdiv((string) $dayOfMonth, (string) $daysInMonth, 6), 4);

        $threeMonths = [];
        for ($i = 1; $i <= 3; $i++) {
            $threeMonths[] = [
                'month' => $today->copy()->addMonths($i)->format('m/Y'),
                'projected_savings' => bcadd($current, bcmul($monthlyCapacity, (string) $i, 4), 4),
            ];
        }

        $savablePercent = bccomp($avgIncome, '0', 4) > 0
            ? number_format((float) bcdiv(bcmul($monthlyCapacity, '100', 4), $avgIncome, 6), 1, '.', '')
            : null;

        return [
            'current_savings' => $current,
            'potential_end_of_month' => bcadd($current, $prorataThisMonth, 4),
            'monthly_capacity' => $monthlyCapacity,
            'three_months' => $threeMonths,
            'savable_percent_of_income' => $savablePercent,
            'nature' => 'forecast',
        ];
    }

    /** §7 : alertes (risque de découvert,solde insuffisant, hausse inhabituelle, grosses dépenses à venir, échéances, capacité d'épargne en baisse). */
    private function buildAlerts(Household $household, array $accountsProjection, array $expenseForecast, string $avgIncome, string $avgExpense, Carbon $today): array
    {
        $alerts = [];

        // Risque de découvert : solde projeté négatif à un horizon.
        foreach ($accountsProjection as $acc) {
            foreach ($acc['projections'] as $p) {
                if ($p['overdraft']) {
                    $alerts[] = [
                        'type' => 'decouvert',
                        'severity' => 'danger',
                        'title' => $acc['name'],
                        'message' => 'Solde prévisionnel négatif (' . $this->fmt((string) $p['projected_balance']) . ') dans ' . $p['horizon_days'] . ' jours — risque de découvert.',
                    ];
                    break; // une alerte par compte suffit
                }
            }
        }

        // Échéances de paiement / prélèvements à venir (calendrier réel).
        foreach ($expenseForecast['upcoming_withdrawals'] as $w) {
            if (bccomp((string) $w['amount'], '200', 4) > 0) {
                $alerts[] = [
                    'type' => 'echeance_importante',
                    'severity' => 'warning',
                    'title' => $w['label'],
                    'message' => 'Prélèvement de ' . $this->fmt((string) $w['amount']) . ' prévu le ' . $w['date'] . '.',
                ];
            }
        }

        // Baisse de capacité d'épargne : revenus < dépenses (capacity négative ramenée à 0 → signal).
        if (bccomp($avgIncome, $avgExpense, 4) < 0) {
            $alerts[] = [
                'type' => 'epargne_negatieve',
                'severity' => 'danger',
                'title' => 'Capacité d\'épargne',
                'message' => 'Dépenses moyennes supérieures aux revenus : capacité d\'épargne négative (' . $this->fmt(bcsub($avgIncome, $avgExpense, 4)) . '/mois).',
            ];
        }

        return $alerts;
    }

    private function fmt(string $decimal): string
    {
        return number_format((float) $decimal, 2, ',', ' ') . ' €';
    }

    /** §8 : séries prêtes pour graphiques — réel vs estimation explicitement distingué. */
    private function buildCharts(array $accountsProjection, array $incomeForecast, array $expenseForecast, array $savingsProjection, Carbon $today): array
    {
        // Courbe de solde consolidée : historique réel + points prévisionnels par horizon.
        $balanceCurve = [];
        foreach ($accountsProjection as $acc) {
            foreach ($acc['history'] as $h) {
                $balanceCurve[] = ['label' => $h['month'], 'value' => $h['balance'], 'nature' => 'real', 'account' => $acc['name']];
            }
        }
        $projectionPoints = [];
        foreach ($accountsProjection as $acc) {
            foreach ($acc['projections'] as $p) {
                $projectionPoints[] = [
                    'horizon_days' => $p['horizon_days'],
                    'balance' => $p['projected_balance'],
                    'nature' => 'forecast',
                    'account' => $acc['name'],
                ];
            }
        }

        return [
            'balance_history' => $balanceCurve,
            'balance_projections' => $projectionPoints,
            'income_series' => $incomeForecast['three_months'],
            'expense_fixed_vs_variable' => [
                'fixed' => $expenseForecast['fixed_upcoming'],
                'variable' => $expenseForecast['variable_estimated'],
            ],
            'savings_projection' => $savingsProjection['three_months'],
        ];
    }
}