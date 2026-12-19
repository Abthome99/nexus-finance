<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Services\ForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ForecastController extends Controller
{
    /**
     * Prévisions financières à 7/30/60/90 jours (spec Module 13) :
     * base calculée sur les transactions POSTÉES des 90 derniers jours + solde réel des comptes,
     * 3 scénarios aux hypothèses affichées, incertitude chiffrée par le service.
     */
    public function projections(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'horizon' => ['nullable', 'integer', 'in:7,30,60,90'],
            'scenario' => ['nullable', 'in:optimistic,realistic,cautious'],
        ]);
        $horizon = (int) ($data['horizon'] ?? 30);

        // Solde actuel réel = solde initial + écritures partie double (schéma comptable du projet).
        $rows = \Illuminate\Support\Facades\DB::select(
            "SELECT a.initial_balance,
                    COALESCE(SUM(j.debit), 0) AS d, COALESCE(SUM(j.credit), 0) AS c
             FROM accounts a
             LEFT JOIN journal_lines j ON j.account_id = a.id
             WHERE a.household_id = ?
             GROUP BY a.id, a.initial_balance", [$household->id]
        );
        $balanceNow = 0.0;
        foreach ($rows as $r) {
            $balanceNow += (float) $r->initial_balance + (float) $r->d - (float) $r->c;
        }
        $balanceNow = round($balanceNow, 2);

        // Flux moyens sur 90 jours glissants (transactions postées uniquement).
        $from = now()->subDays(90)->format('Y-m-d');
        $txs = Transaction::where('household_id', $household->id)
            ->where('status', 'posted')
            ->whereDate('date', '>=', $from)
            ->get(['date', 'type', 'amount']);

        $income90 = 0.0; $expense90 = 0.0;
        foreach ($txs as $t) {
            $amt = (float) $t->amount;
            if (in_array($t->type, ['income', 'refund'], true)) { $income90 += $amt; }
            elseif ($t->type === 'expense') { $expense90 += $amt; }
        }

        // Moyennes journalières sur la période réelle observée (bornes 0 si peu de données).
        $days = max(1, min(90, now()->subDays(90)->diffInDays(now())));
        $avgIncome = round($income90 / $days, 2);
        $avgExpense = round($expense90 / $days, 2);

        // Estimation de la part récurrente du mois (charges actives) — informational.
        $recurringMonthly = round((float) Subscription::where('household_id', $household->id)
            ->where('status', 'active')
            ->get()->sum(fn ($s) => $s->monthlyEquivalent()), 2);

        // Les 3 scénarios sont TOUJOURS calculés (ghost lines + comparaison instantanée).
        $scenarios = [];
        foreach (['optimistic', 'realistic', 'cautious'] as $sc) {
            $r = ForecastService::project($balanceNow, $avgIncome, $avgExpense, $horizon, $sc);
            $last = end($r['points']);
            $scenarios[$sc] = [
                'assumptions' => $r['assumptions'],
                'uncertainty_percent' => $r['uncertainty_percent'],
                'balance_end' => $last !== false ? (float) $last['balance'] : 0.0,
                'points' => $r['points'],
            ];
        }

        return response()->json([
            'horizon_days' => $horizon,
            'balance_now' => $balanceNow,
            'avg_daily_income' => $avgIncome,
            'avg_daily_expense' => $avgExpense,
            'recurring_monthly_estimate' => $recurringMonthly,
            'sampled_transactions' => count($txs),
            'period_days' => $days,
            'scenarios' => $scenarios,
            'method_note' => 'Projection linéaire sur moyennes réelles des 90 derniers jours (transactions postées). Les charges récurrentes sont déjà incluses dans les dépenses observées — aucune double comptabilisation.',
        ]);
    }

    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }
}
