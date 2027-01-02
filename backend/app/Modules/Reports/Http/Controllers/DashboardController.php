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
}