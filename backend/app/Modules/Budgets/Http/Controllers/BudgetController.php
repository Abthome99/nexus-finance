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

    /** Modifier un budget (nom, catégorie, montant, période). La consommation réelle est
     *  recalculée à la volée : aucune donnée transactionnelle n'est dupliquée (règle 6). */
    public function update(Request $request, string $budget): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $budget], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de budget invalide.'], 422);
        }

        $existing = Budget::query()
            ->where('household_id', $household->id)
            ->where('id', $budget)
            ->firstOrFail(); // 404 si absent ou hors foyer (isolation — règle 3).

        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:150'],
            'category_id'  => ['nullable', 'uuid'],
            'amount'       => ['required', 'numeric', 'min:0.01'],
            'period_start' => ['required', 'date'],
            'period_end'   => ['required', 'date', 'after:period_start'],
        ]);

        // La catégorie rattachée doit appartenir AU foyer courant (règle 3).
        if (($validated['category_id'] ?? null) !== null) {
            $catExists = \App\Modules\Categories\Models\Category::query()
                ->where('id', $validated['category_id'])
                ->where('household_id', $household->id)
                ->exists();
            if (!$catExists) {
                return response()->json(['message' => 'Catégorie introuvable dans ce foyer.'], 422);
            }
        }

        $existing->update([
            'name'         => $validated['name'],
            'category_id'  => $validated['category_id'] ?? null,
            'amount'       => $validated['amount'],
            'period_start' => $validated['period_start'],
            'period_end'   => $validated['period_end'],
        ]);

        return response()->json(['data' => $this->tracker->track($existing)]);
    }

    /** Supprimer un budget — simple ligne de prévision, aucune écriture comptable dédiée :
     *  la suppression est sans risque pour les soldes (règle 6). 404 si hors foyer. */
    public function destroy(Request $request, string $budget): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $budget], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de budget invalide.'], 422);
        }

        $existing = Budget::query()
            ->where('household_id', $household->id)
            ->where('id', $budget)
            ->firstOrFail();

        $existing->delete();

        return response()->json(['message' => 'Budget supprimé.'], 200);
    }
}