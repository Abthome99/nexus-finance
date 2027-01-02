<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Models\User;
use App\Modules\Reports\Services\ReportService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class ReportController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ReportService $service,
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
}