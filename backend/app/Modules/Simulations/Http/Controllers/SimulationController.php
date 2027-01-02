<?php

namespace App\Modules\Simulations\Http\Controllers;

use App\Models\User;
use App\Modules\Simulations\Services\SimulationService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SimulationController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly SimulationService $service,
    ) {}

    /** Lancer une simulation (credit|early_repayment|income_change|expense_change). */
    public function run(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'type' => ['required', 'in:credit,early_repayment,income_change,expense_change'],
            'capital' => ['nullable', 'numeric'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'insurance_monthly' => ['nullable', 'numeric', 'min:0'],
            'loan_id' => ['nullable', 'uuid'],
            'amount' => ['nullable', 'numeric'],
            'monthly_delta' => ['nullable'],
            'horizon_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        try {
            $result = $this->service->run($household, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $result]);
    }
}