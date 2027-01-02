<?php

namespace App\Modules\Workspaces\Services;

use App\Models\User;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Résolution du foyer courant + isolation systématique.
 *
 * Règle absolue du projet : chaque requête porte un foyer résolu (en-tête X-Household-Id
 * ou paramètre household) ET vérifie l'appartenance de l'utilisateur via ses memberships,
 * sinon 403 — jamais de donnée d'un foyer vers un autre utilisateur.
 */
class HouseholdResolver
{
    public function resolveForUser(Request $request, User $user): Household
    {
        $householdId = $request->header('X-Household-Id') ?? $request->input('household');

        if ($householdId === null || $householdId === '') {
            throw new NotFoundHttpException('Aucun foyer spécifié (en-tête X-Household-Id ou paramètre household).');
        }

        $household = Household::query()->find($householdId);
        if ($household === null) {
            throw new NotFoundHttpException('Foyer introuvable.');
        }

        $isMember = HouseholdMember::query()
            ->where('household_id', $household->id)
            ->where('user_id', $user->id)
            ->exists();

        if (!$isMember) {
            throw new AccessDeniedHttpException('Accès refusé : vous n\'êtes pas membre de ce foyer.');
        }

        return $household;
    }

    /** Rôles effectifs de l'utilisateur dans un foyer (owner/admin/member). */
    public function roleIn(Household $household, User $user): ?string
    {
        $membership = HouseholdMember::query()
            ->where('household_id', $household->id)
            ->where('user_id', $user->id)
            ->first();

        return $membership?->role;
    }
}