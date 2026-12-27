<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /**
     * Résout et vérifie le foyer actif — même pattern que PatrimoineController.
     */
    private function resolveHousehold(Request $request): string
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403,
            'Accès refusé à ce foyer.'
        );
        return $hid;
    }

    /**
     * Rapports financiers sur une période — agrégats calculés depuis les
     * transactions RÉELLES du foyer. Virements exclus du net (neutres entre comptes).
     */
    public function summary(Request $request)
    {
        $hid = $this->resolveHousehold($request);

        $validated = $request->validate([
            'from' => 'nullable|date',
            'to'   => 'nullable|date|after_or_equal:from',
        ]);
        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to   = $validated['to'] ?? now()->endOfMonth()->toDateString();

        // 1) Totaux par type — UNIQUEMENT les transactions publiées :
        // les transactions annulées (voided) ne doivent jamais compter,
        // exactement comme sur le dashboard et la liste des transactions.
        $totals = DB::table('transactions')
            ->whereBetween('date', [$from, $to])
            ->where('household_id', $hid)
            ->where('status', 'posted')
            ->groupBy('type')
            ->get(['type', DB::raw('SUM(amount) AS total'), DB::raw('COUNT(*) AS nb')])
            ->keyBy('type');

        $income  = (float) ($totals->get('income')->total ?? 0)
                 + (float) ($totals->get('refund')->total ?? 0);
        $expense = (float) ($totals->get('expense')->total ?? 0);
        $net     = $income - $expense;

        // 2) Série mensuelle (revenus vs dépenses), 24 mois maximum — publiées seulement.
        $monthly = DB::table('transactions')
            ->whereBetween('date', [$from, $to])
            ->where('household_id', $hid)
            ->where('status', 'posted')
            ->selectRaw("TO_CHAR(date, 'YYYY-MM') AS mois, "
                . "SUM(CASE WHEN type IN ('income','refund') THEN amount ELSE 0 END) AS revenus, "
                . "SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) AS depenses")
            ->groupByRaw("TO_CHAR(date, 'YYYY-MM')")
            ->orderBy('mois')
            ->limit(24)
            ->get();

        // 3) Classement par catégorie (dépenses puis revenus).
        $catQuery = fn (string $type) => DB::table('transactions')
            ->join('categories', 'categories.id', '=', 'transactions.category_id')
            ->whereBetween('transactions.date', [$from, $to])
            ->where('transactions.household_id', $hid)
            ->where('transactions.status', 'posted')
            ->where('transactions.type', $type)
            ->selectRaw('categories.name AS categorie, SUM(transactions.amount) AS total, COUNT(*) AS nb')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $catExp = $catQuery('expense');
        $catInc = $catQuery('income');

        // Montants sans catégorie : on les inclut explicitement pour que le
        // classement représente 100 % du total (sinon les rapports paraissent faux).
        $sansCatExp = DB::table('transactions')
            ->whereBetween('date', [$from, $to])
            ->where('household_id', $hid)
            ->where('status', 'posted')
            ->where('type', 'expense')
            ->whereNull('category_id')
            ->selectRaw("COUNT(*) AS nb, COALESCE(SUM(amount), 0) AS total")
            ->first();
        if ($sansCatExp && (float) $sansCatExp->total > 0) {
            $catExp->push((object) [
                'categorie' => 'Sans catégorie',
                'total' => $sansCatExp->total,
                'nb' => $sansCatExp->nb,
            ]);
            $catExp = $catExp->sortByDesc('total')->values();
        }

        return response()->json([
            'period' => ['from' => $from, 'to' => $to],
            'totals' => [
                'revenus' => round($income, 2),
                'depenses' => round($expense, 2),
                'net' => round($net, 2),
                'nombre_operations' => (int) $totals->sum('nb'),
            ],
            'mois_par_mois' => $monthly->map(fn ($m) => [
                'mois' => $m->mois,
                'revenus' => round((float) $m->revenus, 2),
                'depenses' => round((float) $m->depenses, 2),
            ]),
            'top_depenses_categories' => $catExp->map(fn ($c) => [
                'categorie' => $c->categorie,
                'total' => round((float) $c->total, 2),
                'nombre' => (int) $c->nb,
                'pourcentage' => $expense > 0 ? round(((float) $c->total / $expense) * 100, 1) : 0.0,
            ]),
            'top_revenus_categories' => $catInc->map(fn ($c) => [
                'categorie' => $c->categorie,
                'total' => round((float) $c->total, 2),
                'nombre' => (int) $c->nb,
                'pourcentage' => $income > 0 ? round(((float) $c->total / $income) * 100, 1) : 0.0,
            ]),
        ]);
    }
}
