<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Household;
use App\Models\Merchant;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Fournisseurs et organismes (module 9 « Charges fixes & abonnements »).
 * Chaque fournisseur regroupe les charges/abonnements qui lui sont rattachés.
 */
class MerchantsController extends Controller
{
    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    /** Liste des fournisseurs + charges rattachées + coût mensuel équivalent. */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $merchants = Merchant::where('household_id', $household->id)
            ->with('category:id,name,icon,color')
            ->orderBy('name')->get();

        $data = $merchants->map(function (Merchant $m) {
            $linked = Subscription::where('merchant_id', $m->id)->get();
            $activeMonthly = round($linked->where('status', Subscription::STATUS_ACTIVE)
                ->sum(fn ($s) => $s->monthlyEquivalent()), 2);

            return [
                'id' => $m->id,
                'name' => $m->name,
                'normalized_name' => $m->normalized_name,
                'category' => $m->category ? ['id' => $m->category->id, 'name' => $m->category->name, 'icon' => $m->category->icon, 'color' => $m->category->color] : null,
                'linked_count' => $linked->count(),
                'active_monthly_equivalent' => $activeMonthly,
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'category_id' => 'nullable|uuid',
        ]);

        if (! empty($data['category_id'])) {
            abort_unless(
                Category::where('id', $data['category_id'])->where('household_id', $household->id)->exists(),
                403, 'La catégorie n’appartient pas à ce foyer.'
            );
        }

        $merchant = Merchant::create([
            'household_id' => $household->id,
            'name' => $data['name'],
            // Nom normalisé pour le regrouping/dédoublonnage automatique.
            'normalized_name' => mb_strtolower(trim($data['name'])),
            'category_id' => $data['category_id'] ?? null,
        ]);

        return response()->json($merchant, 201);
    }

    public function update(Request $request, Merchant $merchant)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($merchant->household_id === $household->id, 403);

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'category_id' => 'nullable|uuid',
        ]);

        if (isset($data['category_id']) && ! empty($data['category_id'])) {
            abort_unless(
                Category::where('id', $data['category_id'])->where('household_id', $household->id)->exists(),
                403, 'La catégorie n’appartient pas à ce foyer.'
            );
        }

        if (isset($data['name'])) {
            $merchant->normalized_name = mb_strtolower(trim($data['name']));
        }
        $merchant->update($data);

        return response()->json($merchant->fresh());
    }

    /** Suppression refusée si des charges sont rattachées (intégrité des données). */
    public function destroy(Request $request, Merchant $merchant)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($merchant->household_id === $household->id, 403);

        $linked = Subscription::where('merchant_id', $merchant->id)->count();
        if ($linked > 0) {
            return response()->json([
                'message' => "Impossible : {$linked} charge(s) rattachée(s) à ce fournisseur.",
            ], 409);
        }

        $merchant->delete();
        return response()->noContent();
    }
}