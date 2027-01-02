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

        $categories = Category::where('household_id', $household->id)->orderBy('name')->get();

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
}