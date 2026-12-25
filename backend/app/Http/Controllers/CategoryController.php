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
            'name' => ['required', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:32'],
            'color' => ['nullable', 'string', 'max:16'],
            'parent_id' => ['nullable', 'uuid'],
        ]);

        // Un parent doit appartenir au même foyer (isolation stricte).
        if (! empty($data['parent_id'])) {
            abort_unless(
                Category::where('id', $data['parent_id'])->where('household_id', $household->id)->exists(),
                403, 'Catégorie parente hors foyer.'
            );
        }

        $category = $household->categories()->create($data);

        return response()->json($category, 201);
    }

    public function update(Request $request, Category $category)
    {
        abort_unless($category->household_id === Auth::user()->memberships()->where('household_id', $category->household_id)->value('household_id'), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:32'],
            'color' => ['nullable', 'string', 'max:16'],
            'parent_id' => ['nullable', 'uuid'],
        ]);

        // Garde anti-cycle : une catégorie ne peut pas devenir elle-même,
        // ni l'un de ses propres descendants, son parent.
        if (array_key_exists('parent_id', $data) && ! empty($data['parent_id'])) {
            $parentId = (string) $data['parent_id'];
            abort_unless(
                Category::where('id', $parentId)->where('household_id', $category->household_id)->exists(),
                403, 'Catégorie parente hors foyer.'
            );
            $descendantIds = collect([$parentId]);
            do {
                $before = $descendantIds->count();
                $ids = Category::whereIn('parent_id', $descendantIds->all())->pluck('id')->all();
                $descendantIds = $descendantIds->merge($ids)->unique();
            } while ($descendantIds->count() > $before);

            if ($descendantIds->contains((string) $category->id)) {
                return response()->json(['message' => 'Modification impossible : cette catégorie est déjà parente de la destination choisie.'], 422);
            }
        }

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

    /**
     * Catalogue complet du foyer : catégories principales + sous-catégories.
     * Règle d'idempotence : firstOrCreate sur (household_id, name) — ré-executable sans doublon.
     * La hiérarchie est portée par parent_id ; les parents sont créés en premier.
     */
    public const DEFAULT_CATALOG = [
        ['name' => 'Dépenses courantes', 'icon' => '🛒', 'color' => '#f97316', 'children' => [
            ['name' => 'Alimentation et courses', 'icon' => '🍎'],
            ['name' => 'Restaurants et cafés', 'icon' => '🍽️'],
            ['name' => 'Logement et loyer', 'icon' => '🏠'],
            ['name' => 'Électricité, gaz et eau', 'icon' => '⚡'],
            ['name' => 'Téléphone et Internet', 'icon' => '📶'],
            ['name' => 'Assurances', 'icon' => '🛡️'],
            ['name' => 'Santé et pharmacie', 'icon' => '💊'],
            ['name' => 'Habillement', 'icon' => '👕'],
            ['name' => 'Beauté et soins personnels', 'icon' => '💄'],
            ['name' => 'Loisirs et divertissements', 'icon' => '🎮'],
            ['name' => 'Voyages et vacances', 'icon' => '✈️'],
            ['name' => 'Transports et carburant', 'icon' => '⛽'],
            ['name' => 'Automobile et entretien', 'icon' => '🚗'],
            ['name' => 'Abonnements', 'icon' => '📺'],
            ['name' => 'Éducation et formation', 'icon' => '🎓'],
            ['name' => 'Enfants et famille', 'icon' => '👶'],
            ['name' => 'Animaux', 'icon' => '🐾'],
            ['name' => 'Impôts et taxes', 'icon' => '🏛️'],
            ['name' => 'Frais bancaires', 'icon' => '💳'],
            ['name' => 'Dons et associations', 'icon' => '❤️'],
            ['name' => 'Cadeaux', 'icon' => '🎁'],
        ]],
        ['name' => 'Revenus', 'icon' => '💰', 'color' => '#10b981', 'children' => [
            ['name' => 'Salaire', 'icon' => '💼'],
            ['name' => 'Primes et bonus', 'icon' => '🎯'],
            ['name' => 'Revenus indépendants', 'icon' => '🧾'],
            ['name' => 'Revenus professionnels', 'icon' => '📈'],
            ['name' => 'Loyers perçus', 'icon' => '🏢'],
            ['name' => 'Dividendes', 'icon' => '📊'],
            ['name' => 'Intérêts bancaires', 'icon' => '🏦'],
            ['name' => 'Remboursements', 'icon' => '↩️'],
            ['name' => 'Prestations et aides', 'icon' => '🤝'],
            ['name' => 'Autres revenus', 'icon' => '➕'],
        ]],
        ['name' => 'Épargne et investissements', 'icon' => '🌱', 'color' => '#8b5cf6', 'children' => [
            ['name' => 'Épargne', 'icon' => '💰'],
            ['name' => 'Livret A et livrets réglementés', 'icon' => '🏦'],
            ['name' => 'Assurance-vie', 'icon' => '🛡️'],
            ['name' => 'PEA', 'icon' => '📈'],
            ['name' => 'Compte-titres', 'icon' => '🗂️'],
            ['name' => 'Actions', 'icon' => '📊'],
            ['name' => 'ETF', 'icon' => '🧺'],
            ['name' => 'Cryptomonnaies', 'icon' => '₿'],
            ['name' => 'Immobilier', 'icon' => '🏠'],
            ['name' => 'Investissements divers', 'icon' => '🔀'],
        ]],
        ['name' => 'Opérations financières', 'icon' => '🔄', 'color' => '#0ea5e9', 'children' => [
            ['name' => 'Virements internes', 'icon' => '🔁'],
            ['name' => 'Virements entrants', 'icon' => '⬇️'],
            ['name' => 'Virements sortants', 'icon' => '⬆️'],
            ['name' => 'Prélèvements', 'icon' => '📤'],
            ['name' => 'Retraits d’espèces', 'icon' => '💵'],
            ['name' => 'Dépôts d’espèces', 'icon' => '🪙'],
            ['name' => 'Remboursements de crédits', 'icon' => '🏦'],
            ['name' => 'Remboursements entre particuliers', 'icon' => '👥'],
            ['name' => 'Régularisations', 'icon' => '⚖️'],
            ['name' => 'Opérations exceptionnelles', 'icon' => '⚠️'],
        ]],
    ];

    /** Seed initial : catégories standard du foyer (prêtes à l'emploi). */
    public function seedDefaults(Request $request)
    {
        $household = $this->resolveHousehold($request);

        // Catalogue hiérarchique complet.
        foreach (self::DEFAULT_CATALOG as $parent) {
            $cat = Category::firstOrCreate(
                ['household_id' => $household->id, 'name' => $parent['name']],
                $parent + ['is_system' => false]
            );
            foreach ($parent['children'] as $child) {
                $childCat = Category::firstOrCreate(
                    ['household_id' => $household->id, 'name' => $child['name']],
                    [
                        'icon' => $child['icon'],
                        'color' => $parent['color'],
                        'is_system' => false,
                    ]
                );
                // Réconciliation : si la sous-catégorie existait déjà sans parent
                // (seed legacy antérieur), on l'attache à sa famille — sans jamais
                // écraser un rattachement fait exprès par l'utilisateur.
                if ($childCat->parent_id === null) {
                    $childCat->update(['parent_id' => $cat->id]);
                }
            }
        }

        return response()->json(['data' => $household->categories()->orderBy('name')->get()], 201);
    }

    /** Catalogue de dépenses historique (conservé pour compatibilité ; non utilisé par seedDefaults). */
    public function legacyDefaults(Request $request)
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
