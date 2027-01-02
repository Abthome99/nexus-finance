<?php

namespace App\Modules\Workspaces\Http\Controllers;

use App\Models\User;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HouseholdController
{
    /** Lister mes foyers (je suis membre). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $households = Household::query()
            ->whereExists(function ($q) use ($user) {
                $q->select(DB::raw(1))
                    ->from('household_members')
                    ->whereColumn('household_members.household_id', 'households.id')
                    ->where('household_members.user_id', $user->id);
            })
            ->get()
            ->map(function (Household $h) use ($user) {
                $role = HouseholdMember::query()
                    ->where('household_id', $h->id)
                    ->where('user_id', $user->id)
                    ->value('role');

                return [
                    'id'   => $h->id,
                    'name' => $h->name,
                    'role' => $role,
                ];
            });

        return response()->json(['data' => $households]);
    }

    /** Créer un foyer — le créateur en devient owner automatiquement (atomique). */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $household = DB::transaction(function () use ($validated, $user) {
            $household = Household::create($validated);

            HouseholdMember::create([
                'household_id' => $household->id,
                'user_id'      => $user->id,
                'role'         => HouseholdMember::ROLE_OWNER,
            ]);

            return $household;
        });

        return response()->json(['data' => $household], 201);
    }
}