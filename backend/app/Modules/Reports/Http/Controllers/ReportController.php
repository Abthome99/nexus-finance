<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Models\User;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Reports\Services\ReportsService;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class ReportController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ReportService $service,
        private readonly ReportsService $reports,
    ) {}

    /** Rapport de synthèse : totaux, série mensuelle, top catégories (avec « Sans catégorie »). */
    public function summary(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return response()->json([
            'data' => $this->service->summary($household, $validated['from'] ?? null, $validated['to'] ?? null),
        ]);
    }

    // ======================================================================
    //  Suite de rapports (§1) + filtres/périodes/comparaison (§3).
    //  Toutes s'appuient sur ReportsService — règles identiques au Dashboard (§7).
    // ======================================================================

    /** Règles de validation communes (preset OU période personnalisée + filtres compte/catégorie/type). */
    private function filterRules(): array
    {
        return [
            'preset' => ['nullable', 'in:day,week,month,quarter,year'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'account_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:revenu,depense,virement,remboursement'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ];
    }

    /** Extrait les filtres validés (+ year optionnel) depuis la requête. */
    private function filtersFrom(Request $request): array
    {
        $validated = $request->validate($this->filterRules());

        return [
            'preset' => $validated['preset'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'account_id' => $validated['account_id'] ?? null,
            'category' => $validated['category'] ?? null,
            'type' => $validated['type'] ?? null,
            'year' => isset($validated['year']) ? (int) $validated['year'] : null,
        ];
    }

    private function householdOf(Request $request): Household
    {
        /** @var User $user */
        $user = $request->user();
        return $this->resolver->resolveForUser($request, $user);
    }

    /** §1.A Bilan mensuel + évolution vs mois précédent + série. */
    public function monthly(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'data' => $this->reports->monthlyReport($this->householdOf($request), $this->filtersFrom($request)),
        ]);
    }

    /** §1.B Bilan annuel + épargne réalisée + moyennes + comparaison années précédentes. */
    public function yearly(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'data' => $this->reports->yearlyReport($this->householdOf($request), $this->filtersFrom($request)),
        ]);
    }

    /** §1.C Rapport par catégorie : montants, %, classement, évolution, comparaison période précédente. */
    public function category(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'data' => $this->reports->categoryReport($this->householdOf($request), $this->filtersFrom($request)),
        ]);
    }

    /** §1.D Rapport des revenus : répartition par source + historique + évolution mensuelle. */
    public function income(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'data' => $this->reports->incomeReport($this->householdOf($request), $this->filtersFrom($request)),
        ]);
    }

    /** §1.E Rapport des comptes : soldes, entrées/sorties, évolution des soldes. */
    public function accounts(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'data' => $this->reports->accountsReport($this->householdOf($request), $this->filtersFrom($request)),
        ]);
    }

    /** §3 Comparaison de deux périodes : totaux A vs B + écarts (B = période précédente par défaut). */
    public function comparison(Request $request): \Illuminate\Http\JsonResponse
    {
        $household = $this->householdOf($request);
        $filters = $this->filtersFrom($request);

        [$fromA, $toA] = $this->reports->resolvePeriod($filters);

        // Période B : explicite (compare_from/compare_to) sinon période précédente de même durée.
        $cf = $request->input('compare_from');
        $ct = $request->input('compare_to');
        if ($cf !== null && $ct !== null) {
            $fromB = \Illuminate\Support\Carbon::parse($cf)->toDateString();
            $toB = \Illuminate\Support\Carbon::parse($ct)->toDateString();
        } else {
            $days = \Illuminate\Support\Carbon::parse($fromA)->diffInDays(\Illuminate\Support\Carbon::parse($toA)) + 1;
            $fromB = \Illuminate\Support\Carbon::parse($fromA)->copy()->subDays($days)->toDateString();
            $toB = \Illuminate\Support\Carbon::parse($fromA)->copy()->subDay()->toDateString();
        }

        $a = $this->reports->periodTotals($household, $fromA, $toA, $filters);
        $b = $this->reports->periodTotals($household, $fromB, $toB, $filters);

        return response()->json([
            'data' => [
                'period_a' => ['from' => $fromA, 'to' => $toA],
                'period_b' => ['from' => $fromB, 'to' => $toB],
                'a' => $a,
                'b' => $b,
                'delta' => [
                    'income' => $this->reports->percentChangePublic($b['income'], $a['income']),
                    'expense' => $this->reports->percentChangePublic($b['expense'], $a['expense']),
                    'net' => $this->reports->percentChangePublic($b['net'], $a['net']),
                ],
            ],
        ]);
    }
}