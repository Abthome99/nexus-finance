<?php

namespace App\Modules\Authentication\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Authentification et utilisateurs (Module 1) — API Sanctum.
 * Inscription, connexion, déconnexion (révocation du jeton courant), profil.
 * Les mots de passe sont hashés (cast 'hashed' du modèle) ; aucune donnée en clair.
 */
class AuthController
{
    /** Inscription : crée le compte + jeton d'API. */
    public function register(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'], // cast 'hashed' du modèle
        ]);

        $accessToken = $user->createToken('auth');

        return response()->json([
            'user' => $user->withoutRelations(),
            'token' => $accessToken->plainTextToken,
        ], 201);
    }

    /** Connexion : vérifie les identifiants puis délivre un jeton Sanctum. */
    public function login(Request $request): \Illuminate\Http\JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Identifiants incorrects.'], // message français, aucune distinction divulguée
            ]);
        }

        // Révoque les jetons 'auth' précédents (une session par appareil — hygiene).
        $user->tokens()->where('name', 'auth')->delete();
        $accessToken = $user->createToken('auth');

        return response()->json([
            'user' => $user->withoutRelations(),
            'token' => $accessToken->plainTextToken,
        ]);
    }

    /** Déconnexion : révoque le jeton courant (jamais de session fantôme). */
    public function logout(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    /** Profil de l'utilisateur authentifié. */
    public function me(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json(['data' => $request->user()->withoutRelations()]);
    }
}