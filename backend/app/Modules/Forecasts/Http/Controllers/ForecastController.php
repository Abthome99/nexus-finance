<?php

namespace App\Modules\Forecasts\Http\Controllers;

use App\Models\User;
use App\Modules\Forecasts\Services\ForecastService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class ForecastController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ForecastService $service,
    ) {}

    /** Prévisions 7/30/60/90 jours — hypothèses explicites, incertitude signalée. */
    public function show(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        return response()->json(['data' => $this->service->project($household)]);
    }
}