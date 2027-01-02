<?php

namespace App\Modules\Savings\Http\Controllers;

use App\Models\User;
use App\Modules\Savings\Models\SavingsGoal;
use App\Modules\Savings\Services\SavingsGoalService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SavingsController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly SavingsGoalService $service,
    ) {}

    /** Objectifs d'épargne du foyer avec progression. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $goals = SavingsGoal::where('household_id', $household->id)->orderBy('created_at')->get();
        $data = $goals->map(fn (SavingsGoal $g) => $this->service->progress($g))->values();

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:150'],
            'target_amount' => ['required', 'numeric', 'min:0.01'],
            'target_date'  => ['nullable', 'date'],
            'status'       => ['nullable', 'in:active,done,paused'],
            'notes'        => ['nullable', 'string'],
        ]);

        try {
            $goal = $this->service->createGoal($household, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->service->progress($goal)], 201);
    }

    /** Versement / retrait sur un objectif (tracé, solde jamais négatif). */
    public function contribute(Request $request, string $goal): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $savingsGoal = SavingsGoal::where('id', $goal)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $validated = $request->validate([
            'type'              => ['required', 'in:deposit,withdrawal'],
            'amount'            => ['required', 'numeric', 'min:0.01'],
            'contribution_date' => ['required', 'date'],
            'account_id'        => ['nullable', 'uuid'],
            'label'             => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $contribution = $this->service->contribute($savingsGoal, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => $contribution,
            'progress' => $this->service->progress($savingsGoal),
        ], 201);
    }
}