<?php

namespace App\Modules\Assets\Http\Controllers;

use App\Models\User;
use App\Modules\Assets\Models\Asset;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class AssetController
{
    public function __construct(private readonly HouseholdResolver $resolver) {}

    /** Patrimoine : actifs + total + répartition par catégorie (données réelles, jamais de démo). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $assets = Asset::where('household_id', $household->id)->orderBy('name')->get();

        $total = '0.0000';
        $byCategory = [];
        foreach ($assets as $asset) {
            $total = bcadd($total, (string) $asset->value, 4);
            $cat = $asset->category;
            $byCategory[$cat] = bcadd($byCategory[$cat] ?? '0', (string) $asset->value, 4);
        }

        return response()->json([
            'data' => $assets,
            'total' => $total,
            'by_category' => $byCategory,
        ]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:'.implode(',', Asset::CATEGORIES)],
            'value' => ['required', 'numeric', 'min:0'],
            'valuation_date' => ['nullable', 'date'],
            'source' => ['required', 'in:'.implode(',', Asset::SOURCES)],
            'notes' => ['nullable', 'string'],
        ]);

        $asset = Asset::create([
            'household_id' => $household->id,
            'name' => $validated['name'],
            'category' => $validated['category'],
            'value' => $validated['value'],
            'valuation_date' => $validated['valuation_date'] ?? null,
            'source' => $validated['source'],
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json(['data' => $asset], 201);
    }
}