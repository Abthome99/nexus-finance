<?php

namespace App\Modules\Categories\Http\Controllers;

use App\Models\User;
use App\Modules\Categories\Models\Category;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class CategoryController
{
    public function __construct(private readonly HouseholdResolver $resolver) {}

    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $query = Category::query()->where('household_id', $household->id);

        // Recherche dans la liste des catégories (§6) — facette facultative.
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where('name', 'ILIKE', '%'.$search.'%');
        }

        $categories = $query->orderBy('name')->get();

        return response()->json(['data' => $categories]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'name'   => ['required', 'string', 'max:100'],
            'type'   => ['required', 'in:'.implode(',', Category::TYPES)],
            'color'  => ['nullable', 'string', 'size:7'],
            'icon'   => ['nullable', 'string', 'max:30'],
        ]);

        $category = Category::create([
            'household_id' => $household->id,
            'name'         => $validated['name'],
            'type'         => $validated['type'],
            'color'        => $validated['color'] ?? '#22d3ee',
            'icon'         => $validated['icon'] ?? null,
        ]);

        return response()->json(['data' => $category], 201);
    }

    /** Modifier une catégorie (nom, type, couleur, icône). Les transactions conservent leur
     *  catégorie sous forme de texte : les modifier reste possible via le CRUD transactions. */
    public function update(Request $request, string $category): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $category], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de catégorie invalide.'], 422);
        }

        $existing = Category::query()
            ->where('household_id', $household->id)
            ->where('id', $category)
            ->firstOrFail(); // 404 si absent ou hors foyer (isolation — règle 3).

        $validated = $request->validate([
            'name'   => ['required', 'string', 'max:100'],
            'type'   => ['required', 'in:'.implode(',', Category::TYPES)],
            'color'  => ['nullable', 'string', 'size:7'],
            'icon'   => ['nullable', 'string', 'max:30'],
        ]);

        $existing->update([
            'name'   => $validated['name'],
            'type'   => $validated['type'],
            'color'  => $validated['color'] ?? $existing->color,
            'icon'   => $validated['icon'] ?? null,
        ]);

        return response()->json(['data' => $existing]);
    }

    /**
     * Supprimer une catégorie. Les budgets rattachés passent à category_id NULL (FK
     * nullOnDelete — leur consommation reste calculée), les transactions gardent leur
     * catégorie en texte (chaîne libre). 404 si hors foyer (isolation — règle 3).
     */
    public function destroy(Request $request, string $category): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $category], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de catégorie invalide.'], 422);
        }

        $existing = Category::query()
            ->where('household_id', $household->id)
            ->where('id', $category)
            ->firstOrFail();

        $existing->delete();

        return response()->json(['message' => 'Catégorie supprimée.'], 200);
    }
}