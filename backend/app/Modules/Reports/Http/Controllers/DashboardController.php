<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Models\User;
use App\Modules\Reports\Services\DashboardService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class DashboardController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly DashboardService $service,
    ) {}

    /** Cockpit : KPIs réels du foyer (solde, revenus/dépenses du mois, reste à vivre, alertes, épargne). */
    public function show(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        return response()->json(['data' => $this->service->build($household)]);
    }

    /**
     * Centre de pilotage : payload analytique complet (KPIs + évolutions, séries mensuelles,
     * répartitions, evolution de solde par compte, épargne, budgets, dernières transactions,
     * alertes, prévisions marquées is_forecast). Filtres : months, from, to, account_id,
     * category, type. Uniquement des données RÉELLES du foyer — virements exclus des flux.
     */
    public function analytics(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'months'     => ['nullable', 'integer', 'min:1', 'max:24'],
            'from'       => ['nullable', 'date'],
            'to'         => ['nullable', 'date'],
            'account_id' => ['nullable', 'uuid'],
            'category'   => ['nullable', 'string', 'max:100'],
            'type'       => ['nullable', 'in:revenu,depense,virement,remboursement'],
        ]);

        $analytics = app(\App\Modules\Reports\Services\DashboardAnalyticsService::class)
            ->analytics($household, $validated);

        return response()->json(['data' => $analytics]);
    }
}