<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\WorkspaceMember;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Auth;

class AuthController extends Controller
{
    /** Inscription + création automatique du foyer personnel. */
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:12|confirmed',
            'household_name' => 'nullable|string|max:100',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => bcrypt($data['password']),
            ]);

            $household = Household::create([
                'name' => $data['household_name'] ?? 'Maison de '.$data['name'],
                'owner_id' => $user->id,
            ]);

            WorkspaceMember::create([
                'household_id' => $household->id,
                'user_id' => $user->id,
                'role' => WorkspaceMember::ROLE_OWNER,
            ]);

            return $user;
        });

        $token = $user->createToken('nexus')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token], 201);
    }

    /** Connexion Sanctum avec limitation stricte (throttle:5,1). */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'device_name' => 'nullable|string|max:255',
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! password_verify($credentials['password'], $user->password)) {
            return response()->json(['message' => 'Identifiants invalides.'], 401);
        }

        $token = $user->createToken($credentials['device_name'] ?? 'web')->plainTextToken;

        return response()->json(['user' => $user, 'token' => $token]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /** Profil courant + foyers memberships. */
    public function me(Request $request)
    {
        $user = $request->user();

        return $user->load([
            'memberships.household',
            'households',
        ]);
    }
}
