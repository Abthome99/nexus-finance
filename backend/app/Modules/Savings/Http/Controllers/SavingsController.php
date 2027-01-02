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

    /** Modifier un objectif d'épargne (nom, montant cible, date cible, statut, notes).
     *  Les versements déjà tracés ne sont jamais réécrits (règle 6). */
    public function update(Request $request, string $goal): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $goal], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant d’objectif invalide.'], 422);
        }

        $savingsGoal = SavingsGoal::where('id', $goal)
            ->where('household_id', $household->id)
            ->firstOrFail(); // 404 si absent ou hors foyer (isolation — règle 3).

        $validated = $request->validate([
            'name'          => ['required', 'string', 'max:150'],
            'target_amount' => ['required', 'numeric', 'min:0.01'],
            'target_date'   => ['nullable', 'date'],
            'status'        => ['nullable', 'in:' . implode(',', SavingsGoal::STATUSES)],
            'notes'         => ['nullable', 'string'],
        ]);

        $savingsGoal->update([
            'name'          => $validated['name'],
            'target_amount' => $validated['target_amount'],
            'target_date'   => $validated['target_date'] ?? null,
            'status'        => $validated['status'] ?? $savingsGoal->status,
            'notes'         => $validated['notes'] ?? null,
        ]);

        return response()->json(['data' => $this->service->progress($savingsGoal)]);
    }

    /**
     * Supprimer un objectif d'épargne : les versements sont purgés en cascade (FK
     * cascadeOnDelete) — suppression assumée, confirmée côté UI. 404 si hors foyer
     * (isolation — règle 3).
     */
    public function destroy(Request $request, string $goal): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $goal], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant d’objectif invalide.'], 422);
        }

        $savingsGoal = SavingsGoal::where('id', $goal)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $savingsGoal->delete(); // Versements en cascade (FK) — plus de trace orpheline.

        return response()->json(['message' => 'Objectif d’épargne supprimé.'], 200);
    }
}