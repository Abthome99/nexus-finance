<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Household;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CategoryController extends Controller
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

    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);
        return response()->json(['data' => $household->categories()->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'icon' => 'nullable|string|max:32',
            'color' => 'nullable|string|max:16',
            'parent_id' => 'nullable|uuid|exists:categories,id',
        ]);

        $category = $household->categories()->create($data);

        return response()->json($category, 201);
    }

    public function update(Request $request, Category $category)
    {
        abort_unless($category->household_id === Auth::user()->memberships()->where('household_id', $category->household_id)->value('household_id'), 403);

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'icon' => 'nullable|string|max:32',
            'color' => 'nullable|string|max:16',
        ]);

        $category->update($data);
        return response()->json($category->fresh());
    }

    /** Suppression interdite si la catégorie porte des transactions (intégrité). */
    public function destroy(Request $request, Category $category)
    {
        abort_unless($category->household_id === Auth::user()->memberships()->where('household_id', $category->household_id)->value('household_id'), 403);

        if ($category->transactions()->exists()) {
            return response()->json(['message' => 'Catégorie liée à des transactions : suppression refusée.'], 409);
        }

        $category->delete();
        return response()->noContent();
    }

    /** Seed initial : catégories standard du foyer (prêtes à l'emploi). */
    public function seedDefaults(Request $request)
    {
        $household = $this->resolveHousehold($request);

        // Catalogue de dépenses étendu (règle d'idempotence : nom + foyer).
        $defaults = [
            // --- Quotidien ---
            ['name' => 'Alimentation', 'icon' => '🍎', 'color' => '#10b981'],
            ['name' => 'Restauration & courses au resto', 'icon' => '🍽️', 'color' => '#f97316'],
            ['name' => 'Logement', 'icon' => '🏠', 'color' => '#8b5cf6'],
            ['name' => 'Entretien de la maison', 'icon' => '🧹', 'color' => '#a3e635'],
            // --- Énergie & communication ---
            ['name' => 'Électricité', 'icon' => '⚡', 'color' => '#fbbf24'],
            ['name' => 'Gaz', 'icon' => '🔥', 'color' => '#fb923c'],
            ['name' => 'Eau', 'icon' => '💧', 'color' => '#38bdf8'],
            ['name' => 'Internet & téléphone', 'icon' => '📶', 'color' => '#0ea5e9'],
            // --- Abonnements & services ---
            ['name' => 'Abonnements', 'icon' => '📺', 'color' => '#f59e0b'],
            ['name' => 'Logiciels & cloud', 'icon' => '☁️', 'color' => '#6366f1'],
            // --- Transport ---
            ['name' => 'Transport', 'icon' => '🚗', 'color' => '#3b82f6'],
            ['name' => 'Carburant & entretien auto', 'icon' => '⛽', 'color' => '#2563eb'],
            ['name' => 'Parking & péages', 'icon' => '🅿️', 'color' => '#1d4ed8'],
            // --- Protection & santé ---
            ['name' => 'Santé', 'icon' => '💊', 'color' => '#ef4444'],
            ['name' => 'Assurances', 'icon' => '🛡️', 'color' => '#14b8a6'],
            ['name' => 'Mutuelle & protection sociale', 'icon' => '🏥', 'color' => '#0d9488'],
            // --- Famille & éducation ---
            ['name' => 'Éducation & école', 'icon' => '🎓', 'color' => '#a855f7'],
            ['name' => 'Famille & enfants', 'icon' => '👶', 'color' => '#f472b6'],
            ['name' => 'Garde & crèche', 'icon' => '🧸', 'color' => '#fb7185'],
            ['name' => 'Animaux', 'icon' => '🐾', 'color' => '#22c55e'],
            // --- Lifestyle ---
            ['name' => 'Loisirs', 'icon' => '🎮', 'color' => '#ec4899'],
            ['name' => 'Sport & bien-être', 'icon' => '⚽', 'color' => '#db2777'],
            ['name' => 'Vacances & voyages', 'icon' => '✈️', 'color' => '#06b6d4'],
            ['name' => 'Vêtements & soins', 'icon' => '🛍️', 'color' => '#e879f9'],
            ['name' => 'Maison & mobilier', 'icon' => '🛋️', 'color' => '#d97706'],
            ['name' => 'Cadeaux & évènements', 'icon' => '🎁', 'color' => '#e11d48'],
            // --- Financier & fiscal ---
            ['name' => 'Impôts & taxes', 'icon' => '🏛️', 'color' => '#64748b'],
            ['name' => 'Frais bancaires', 'icon' => '💳', 'color' => '#334155'],
            ['name' => 'Remboursements de crédits', 'icon' => '🏦', 'color' => '#b91c1c'],
            ['name' => 'Services professionnels', 'icon' => '🔧', 'color' => '#7e22ce'],
            ['name' => 'Épargne', 'icon' => '💰', 'color' => '#059669'],
            ['name' => 'Divers & imprévus', 'icon' => '❓', 'color' => '#94a3b8'],
        ];

        foreach ($defaults as $d) {
            Category::firstOrCreate(
                ['household_id' => $household->id, 'name' => $d['name']],
                $d + ['is_system' => false]
            );
        }

        return response()->json(['data' => $household->categories()->orderBy('name')->get()], 201);
    }
}
