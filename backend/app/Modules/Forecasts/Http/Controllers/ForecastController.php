<?php

namespace App\Modules\Forecasts\Http\Controllers;

use App\Models\User;
use App\Modules\Forecasts\Services\ForecastService;
use App\Modules\Forecasts\Services\ForecastingService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class ForecastController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ForecastService $service,
        private readonly ForecastingService $forecasting,
    ) {}

    /** Prévisions 7/30/60/90 jours — hypothèses explicites, incertitude signalée. */
    public function show(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        return response()->json(['data' => $this->service->project($household)]);
    }

    /**
     * Rubrique « Prévisions » (§1–§9) : payload riche (projections de solde par compte avec
     * découverts, revenus/dépenses/épargne prévisionnels, alertes, séries pour graphiques réel vs
     * estimation, fiabilité + signal d'historique insuffisant). Filtres optionnels : account_id,
     * category, type. Recalculé à chaque appel (§9 actualisation après modification).
     */
    public function overview(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'account_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:revenu,depense,virement,remboursement'],
        ]);

        return response()->json([
            'data' => $this->forecasting->overview($household, [
                'account_id' => $validated['account_id'] ?? null,
                'category' => $validated['category'] ?? null,
                'type' => $validated['type'] ?? null,
            ]),
        ]);
    }
}