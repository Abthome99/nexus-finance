<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetValuation;
use App\Models\Household;
use App\Models\Liability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PatrimoineController extends Controller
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

    /** GET /patrimoine/summary — actifs, passifs, patrimoine net + répartition + évolution. */
    public function summary(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $assets = Asset::where('household_id', $household->id)->get();
        $liabilities = Liability::where('household_id', $household->id)->get();

        $totalAssets = 0.0;
        $byAssetType = [];
        foreach ($assets as $a) {
            $v = (float) $a->current_value;
            $totalAssets += $v;
            $byAssetType[$a->type] = round(($byAssetType[$a->type] ?? 0.0) + $v, 2);
        }

        $totalLiabilities = 0.0;
        $byLiabilityType = [];
        foreach ($liabilities as $l) {
            $b = $l->effectiveBalance();
            $totalLiabilities += $b;
            $byLiabilityType[$l->type] = round(($byLiabilityType[$l->type] ?? 0.0) + $b, 2);
        }

        // Évolution sur 12 mois : valorisations datées des actifs (somme par mois).
        $trend = [];
        for ($i = 11; $i >= 0; $i--) {
            $ref = now()->subMonths($i)->startOfMonth();
            $end = $ref->copy()->endOfMonth();
            // Compatible toutes versions Laravel : dernière valorisation par actif via sortByDesc.
            $sum = AssetValuation::where('household_id', $household->id)
                ->whereBetween('valued_at', [$ref->format('Y-m-d'), $end->format('Y-m-d')])
                ->get(['asset_id', 'value'])
                ->groupBy('asset_id')
                ->map(fn ($g) => (float) ($g->sortByDesc('valued_at')->first()?->value ?? 0))
                ->sum();
            $trend[] = ['month' => $ref->format('Y-m'), 'total' => round((float) $sum, 2)];
        }

        return response()->json([
            'total_assets' => round($totalAssets, 2),
            'total_liabilities' => round($totalLiabilities, 2),
            'net_worth' => round($totalAssets - $totalLiabilities, 2),
            'assets_count' => $assets->count(),
            'liabilities_count' => $liabilities->count(),
            'by_asset_type' => $byAssetType,
            'by_liability_type' => $byLiabilityType,
            'trend_12m' => $trend,
            'disclaimer' => 'Le patrimoine net (actifs − passifs) n’est pas le solde bancaire disponible : ne jamais les confondre.',
        ]);
    }

    /** POST /assets/{asset}/valuations — enregistre une valorisation datée. */
    public function storeValuation(Request $request, Asset $asset)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($asset->household_id === $household->id, 403);

        $data = $request->validate([
            'valued_at' => ['required', 'date'],
            'value' => ['required', 'numeric', 'min:0'],
            'source' => ['nullable', 'in:manuelle,estimation'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $valuation = AssetValuation::create($data + [
            'household_id' => $household->id,
            'asset_id' => $asset->id,
            'source' => $data['source'] ?? 'manuelle',
        ]);

        // La dernière valorisation met à jour la valeur courante de l'actif.
        $asset->update(['current_value' => (float) $data['value']]);

        return response()->json($valuation, 201);
    }

    /** GET /patrimoine/assets — liste des actifs du foyer. */
    public function assetsIndex(Request $request)
    {
        $household = $this->resolveHousehold($request);
        return Asset::where('household_id', $household->id)->orderBy('name')->get();
    }

    /** GET /patrimoine/liabilities — liste des passifs du foyer. */
    public function liabilitiesIndex(Request $request)
    {
        $household = $this->resolveHousehold($request);
        return Liability::where('household_id', $household->id)->orderBy('name')->get();
    }

    /** POST /patrimoine/assets — création d'un actif. */
    public function storeAsset(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['nullable', 'in:' . implode(',', Asset::TYPES)],
            'acquisition_date' => ['nullable', 'date'],
            'current_value' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $asset = Asset::create($data + [
            'household_id' => $household->id,
            'type' => $data['type'] ?? 'autre',
            'current_value' => (float) ($data['current_value'] ?? 0),
            'currency' => strtoupper((string) ($data['currency'] ?? 'EUR')) ?: 'EUR',
        ]);
        return response()->json($asset, 201);
    }

    /** PUT /patrimoine/assets/{asset} — modification. */
    public function updateAsset(Request $request, Asset $asset)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($asset->household_id === $household->id, 403);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['nullable', 'in:' . implode(',', Asset::TYPES)],
            'acquisition_date' => ['nullable', 'date'],
            'current_value' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $asset->update(array_filter($data, fn ($v) => $v !== null));
        return response()->json($asset->fresh());
    }

    /** POST /patrimoine/liabilities — création d'un passif. */
    public function storeLiability(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['nullable', 'in:' . implode(',', Liability::TYPES)],
            'principal_amount' => ['required', 'numeric', 'min:0'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'remaining_balance' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $liability = Liability::create($data + [
            'household_id' => $household->id,
            'type' => $data['type'] ?? 'dette_diverse',
        ]);
        return response()->json($liability, 201);
    }

    /** PUT /patrimoine/liabilities/{liability} — modification. */
    public function updateLiability(Request $request, Liability $liability)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($liability->household_id === $household->id, 403);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['nullable', 'in:' . implode(',', Liability::TYPES)],
            'principal_amount' => ['nullable', 'numeric', 'min:0'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'remaining_balance' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $liability->update(array_filter($data, fn ($v) => $v !== null));
        return response()->json($liability->fresh());
    }

    /** Suppression d'un actif — refusée si des valorisations y sont rattachées ?
     *  Non : cascade FK gère l'historique (suppression assumée côté UI avec confirmation). */
    public function destroyAsset(Request $request, Asset $asset)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($asset->household_id === $household->id, 403);
        $asset->delete();
        return response()->json(['deleted' => true], 200);
    }

    public function destroyLiability(Request $request, Liability $liability)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($liability->household_id === $household->id, 403);
        $liability->delete();
        return response()->json(['deleted' => true], 200);
    }
}
