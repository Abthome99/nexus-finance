<?php

namespace App\Modules\Family\Http\Controllers;

use App\Models\User;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Famille et partage (Module 20) — UI au-dessus du moteur auth/memberships existant.
 * Leçons du projet absorbées :
 * - Seul owner/admin gère les membres ; jamais sur soi-même.
 * - Owner protégé des rétrogradations/retraits.
 * - v1 sans invitation par e-mail (hypothèse honnête affichée dans l'UI — jamais de faux envoi).
 */
class FamilyController
{
    public function __construct(private readonly HouseholdResolver $resolver) {}

    /** Membres du foyer avec rôles et dates d'adhésion. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $members = HouseholdMember::where('household_id', $household->id)
            ->with('user:id,name,email')
            ->orderBy('created_at')
            ->get()
            ->map(fn (HouseholdMember $m) => [
                'id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'role' => $m->role,
                'joined_at' => $m->created_at?->toDateString(),
            ]);

        return response()->json([
            'data' => [
                'household' => ['id' => $household->id, 'name' => $household->name],
                'members' => $members,
                'invitations' => null, // v1 : pas d'invitation par e-mail (honnêteté, jamais de faux)
            ],
        ]);
    }

    /** Changer le rôle d'un membre (owner/admin seulement, jamais sur soi-même, owner protégé). */
    public function updateRole(Request $request, string $member): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $myRole = HouseholdMember::where('household_id', $household->id)
            ->where('user_id', $user->id)
            ->value('role');

        if (!in_array($myRole, [HouseholdMember::ROLE_OWNER, HouseholdMember::ROLE_ADMIN], true)) {
            throw new AccessDeniedHttpException('Seul le owner ou un admin peut gérer les rôles.');
        }

        $target = HouseholdMember::where('household_id', $household->id)->where('id', $member)->firstOrFail();

        if ($target->user_id === $user->id) {
            throw new AccessDeniedHttpException('Vous ne pouvez pas modifier votre propre rôle.');
        }

        $validated = $request->validate([
            'role' => ['required', 'in:owner,admin,member'],
        ]);

        if ($target->role === HouseholdMember::ROLE_OWNER) {
            throw new AccessDeniedHttpException('Le owner du foyer ne peut pas être rétrogradé.');
        }

        $target->update(['role' => $validated['role']]);

        return response()->json(['data' => ['id' => $target->id, 'role' => $target->role]]);
    }

    /** Retirer un membre (owner/admin seulement, jamais sur soi-même, owner protégé). */
    public function removeMember(Request $request, string $member): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $myRole = HouseholdMember::where('household_id', $household->id)
            ->where('user_id', $user->id)
            ->value('role');

        if (!in_array($myRole, [HouseholdMember::ROLE_OWNER, HouseholdMember::ROLE_ADMIN], true)) {
            throw new AccessDeniedHttpException('Seul le owner ou un admin peut retirer des membres.');
        }

        $target = HouseholdMember::where('household_id', $household->id)->where('id', $member)->firstOrFail();

        if ($target->user_id === $user->id) {
            throw new AccessDeniedHttpException('Vous ne pouvez pas vous retirer vous-même.');
        }

        if ($target->role === HouseholdMember::ROLE_OWNER) {
            throw new AccessDeniedHttpException('Le owner du foyer ne peut pas être retiré.');
        }

        $target->delete();

        return response()->json(['message' => 'Membre retiré du foyer.'], 200);
    }
}