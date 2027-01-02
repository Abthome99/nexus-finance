<?php

namespace App\Modules\Budgets\Http\Controllers;

use App\Models\User;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Budgets\Services\BudgetTracker;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class BudgetController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly BudgetTracker $tracker,
    ) {}

    /** Liste des budgets du foyer avec consommation réelle et alertes. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $budgets = Budget::where('household_id', $household->id)->get();
        $tracked = $budgets->map(fn (Budget $b) => $this->tracker->track($b))->values();

        return response()->json(['data' => $tracked]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:150'],
            'category_id'  => ['nullable', 'uuid'],
            'amount'       => ['required', 'numeric', 'min:0.01'],
            'period_start' => ['required', 'date'],
            'period_end'   => ['required', 'date', 'after:period_start'],
        ]);

        $budget = Budget::create([
            'household_id' => $household->id,
            'category_id'  => $validated['category_id'] ?? null,
            'name'         => $validated['name'],
            'amount'       => $validated['amount'],
            'period_start' => $validated['period_start'],
            'period_end'   => $validated['period_end'],
        ]);

        return response()->json(['data' => $this->tracker->track($budget)], 201);
    }
}