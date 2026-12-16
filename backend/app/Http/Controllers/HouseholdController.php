<?php

namespace App\Http\Controllers;

use App\Models\Household;
use Illuminate\Http\Request;

class HouseholdController extends Controller
{
    public function index(Request $request)
    {
        // Foyers où l'utilisateur est membre (propriétaire ou invité).
        $households = $request->user()->memberships()
            ->with('household')
            ->get()
            ->pluck('household')
            ->unique('id');

        return response()->json($households);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'base_currency' => 'nullable|string|size:3',
        ]);

        $household = Household::create([
            'name' => $data['name'],
            'base_currency' => $data['base_currency'] ?? 'EUR',
            'owner_id' => $request->user()->id,
        ]);

        // Rôle owner automatique sur le foyer créé.
        $household->members()->create([
            'user_id' => $request->user()->id,
            'role' => \App\Models\WorkspaceMember::ROLE_OWNER,
        ]);

        return response()->json($household, 201);
    }
}
