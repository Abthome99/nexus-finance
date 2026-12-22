<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FamilyController extends Controller
{
    /** Foyer du foyer courant ou du foyer passé en paramètre (isolation membre obligatoire). */
    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->route('household') ?? $request->input('household_id') ?? $request->header('X-Household-Id');
        if (! $hid) {
            // Foyer par défaut : premier membership du user connecté.
            $first = WorkspaceMember::where('user_id', Auth::id())->orderBy('id')->first();
            abort_unless($first !== null, 404, 'Aucun foyer associé à ce compte.');
            $hid = $first->household_id;
        }
        abort_unless(
            WorkspaceMember::where('household_id', $hid)->where('user_id', Auth::id())->exists()
                || Household::find($hid)?->owner_id === Auth::id(),
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    private function currentMembership(Request $request, Household $household): WorkspaceMember
    {
        $m = WorkspaceMember::where('household_id', $household->id)->where('user_id', Auth::id())->first();
        abort_unless($m !== null, 403);
        return $m;
    }

    /** Membres du foyer (infos publiques limitées : nom, email affiché, rôle, limites). */
    public function members(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $me = $this->currentMembership($request, $household);

        $rows = WorkspaceMember::where('household_id', $household->id)->orderBy('role')->get()
            ->map(function (WorkspaceMember $m) {
                $u = $m->user;
                return [
                    'id' => (int) $m->id,
                    'user_id' => (string) $m->user_id,
                    'name' => $u?->name ?? 'Membre inconnu',
                    'email' => $u?->email ?? null,
                    'role' => $m->role,
                    'monthly_limit' => $m->monthly_limit !== null ? number_format((float) $m->monthly_limit, 2, '.', '') : null,
                    'is_me' => (string) $m->user_id === (string) Auth::id(),
                ];
            });

        return response()->json([
            'household' => ['id' => (string) $household->id, 'name' => $household->name, 'currency' => $household->base_currency],
            'members' => $rows,
            'my_role' => $this->currentMembership($request, $household)->role,
        ]);
    }

    /** Changement de rôle (owner/admin uniquement ; jamais sur soi-même ; dernier owner protégé). */
    public function updateRole(Request $request, WorkspaceMember $member)
    {
        $me = $this->currentMembership($request, Household::findOrFail((string) $member->household_id));
        abort_unless(in_array($me->role, ['owner', 'admin'], true), 403, 'Seul le propriétaire ou un admin peut gérer les rôles.');

        $data = $request->validate(['role' => ['required', 'in:admin,member,viewer']], [
            'role.in' => 'Rôle invalide (admin, member ou viewer).',
        ]);

        if ((string) $member->user_id === (string) Auth::id()) {
            return response()->json(['message' => 'Impossible de modifier votre propre rôle.'], 409);
        }
        if ($member->role === WorkspaceMember::ROLE_OWNER && $data['role'] !== WorkspaceMember::ROLE_OWNER) {
            // Interdit : le transfert de ownership n'est pas géré en v1 (pas d'invitation).
            return response()->json(['message' => 'Le propriétaire ne peut pas être rétrogradé.'], 409);
        }

        $member->update(['role' => $data['role']]);
        return response()->json(['updated' => true, 'role' => $member->fresh()->role]);
    }

    /** Retrait d'un membre (owner/admin ; pas soi-même ni le owner). */
    public function removeMember(Request $request, WorkspaceMember $member)
    {
        $me = $this->currentMembership($request, Household::findOrFail((string) $member->household_id));
        abort_unless(in_array($me->role, ['owner', 'admin'], true), 403, 'Seul le propriétaire ou un admin peut retirer un membre.');

        if ((string) $member->user_id === (string) Auth::id()) {
            return response()->json(['message' => 'Impossible de vous retirer vous-même.'], 409);
        }
        if ($member->role === WorkspaceMember::ROLE_OWNER) {
            return response()->json(['message' => 'Le propriétaire ne peut pas être retiré.'], 409);
        }

        $name = $member->user?->name ?? 'membre';
        $member->delete();
        return response()->json(['removed' => true, 'message' => '« ' . $name . ' » a été retiré du foyer.']);
    }
}