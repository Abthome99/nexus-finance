<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\InvestmentDividend;
use App\Models\InvestmentPosition;
use App\Models\InvestmentValuation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InvestmentsController extends Controller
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

    /** GET /investments/portfolio — agrégats honnêtes (coût, valorisation, +/-values, dividendes). */
    public function portfolio(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $positions = InvestmentPosition::where('household_id', $household->id)->get();
        $dividends = InvestmentDividend::where('household_id', $household->id)
            ->with('position:id,name')->get();

        $cost = 0.0; $value = 0.0; $byKind = []; $rows = [];
        foreach ($positions as $p) {
            $qty = (float) $p->quantity;
            $c = round($qty * (float) $p->acquisition_price, 2);
            // Valorisation : dernier cours connu SI renseigné ; sinon coût d'acquisition
            // (jamais inventé — clairement étiqueté).
            $price = $p->current_price !== null ? (float) $p->current_price : (float) $p->acquisition_price;
            $v = round($qty * $price, 2);
            $cost += $c; $value += $v;
            $byKind[$p->kind] = round(($byKind[$p->kind] ?? 0.0) + $v, 2);

            $divSum = round((float) $dividends->where('position_id', $p->id)->sum('amount_total'), 2);
            $rows[] = [
                'id' => $p->id, 'name' => $p->name, 'kind' => $p->kind, 'ticker' => $p->ticker,
                'quantity' => $qty, 'acquisition_price' => (float) $p->acquisition_price,
                'current_price' => $p->current_price !== null ? (float) $p->current_price : null,
                'source' => $p->current_price_source,
                'cost' => $c, 'value' => $v,
                'gain' => round($v - $c, 2),
                'gain_pct' => $c > 0 ? round((($v - $c) / $c) * 100, 1) : null,
                'dividends_total' => $divSum,
            ];
        }

        $dividendTotal = round((float) $dividends->sum('amount_total'), 2);
        $dividendYear = round((float) $dividends->filter(fn ($d) => $d->paid_at?->format('Y') === (string) now()->format('Y'))->sum('amount_total'), 2);

        usort($rows, fn ($a, $b) => $b['value'] <=> $a['value']);

        return response()->json([
            'positions_count' => $positions->count(),
            'total_cost' => round($cost, 2),
            'total_value' => round($value, 2),
            'total_gain_loss' => round($value - $cost, 2),
            'gain_pct_global' => $cost > 0 ? round(((($value - $cost) / $cost) * 100), 1) : null,
            'dividends_total' => $dividendTotal,
            'dividends_year' => $dividendYear,
            'by_kind' => $byKind,
            'positions' => array_slice($rows, 0, 50),
            'note' => 'Valorisation basée sur les cours saisis par vos soins (source : manuelle ou estimation) — aucune cotation temps réel connectée.',
        ]);
    }

    public function indexPositions(Request $request)
    {
        $household = $this->resolveHousehold($request);
        return InvestmentPosition::where('household_id', $household->id)->orderBy('name')->get();
    }

    public function storePosition(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['nullable', 'in:' . implode(',', InvestmentPosition::KINDS)],
            'ticker' => ['nullable', 'string', 'max:20'],
            'currency' => ['nullable', 'string', 'size:3'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'acquisition_price' => ['required', 'numeric', 'min:0'],
            'acquisition_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $position = InvestmentPosition::create($data + [
            'household_id' => $household->id,
            'kind' => $data['kind'] ?? 'autre',
            'currency' => strtoupper((string) ($data['currency'] ?? 'EUR')) ?: 'EUR',
        ]);
        return response()->json($position, 201);
    }

    public function updatePosition(Request $request, InvestmentPosition $position)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($position->household_id === $household->id, 403);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'kind' => ['nullable', 'in:' . implode(',', InvestmentPosition::KINDS)],
            'ticker' => ['nullable', 'string', 'max:20'],
            'quantity' => ['sometimes', 'numeric', 'min:0'],
            'acquisition_price' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $position->update(array_filter($data, fn ($v) => $v !== null));
        return response()->json($position->fresh());
    }

    public function destroyPosition(Request $request, InvestmentPosition $position)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($position->household_id === $household->id, 403);
        $position->delete();
        return response()->json(['deleted' => true]);
    }

    /** Mise à jour du cours + historique daté (source obligatoire). */
    public function updateValuation(Request $request, InvestmentPosition $position)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($position->household_id === $household->id, 403);

        $data = $request->validate([
            'price_per_unit' => ['required', 'numeric', 'min:0'],
            'source' => ['nullable', 'in:manuelle,estimation'],
            'valued_at' => ['nullable', 'date'],
        ]);

        $valuedAt = $data['valued_at'] ?? now()->format('Y-m-d');
        $source = $data['source'] ?? 'manuelle';

        InvestmentValuation::updateOrCreate(
            ['position_id' => $position->id, 'valued_at' => $valuedAt],
            ['household_id' => $household->id, 'price_per_unit' => (float) $data['price_per_unit'], 'source' => $source]
        );

        $position->update([
            'current_price' => (float) $data['price_per_unit'],
            'current_price_source' => $source,
        ]);

        return response()->json(['ok' => true, 'position' => $position->fresh()], 201);
    }

    /** Encaissement d'un dividende (source tracée). */
    public function storeDividend(Request $request, InvestmentPosition $position)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($position->household_id === $household->id, 403);

        $data = $request->validate([
            'paid_at' => ['required', 'date'],
            'amount_total' => ['required', 'numeric', 'min:0.01'],
            'source' => ['nullable', 'in:manuelle,estimation'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $dividend = InvestmentDividend::create($data + [
            'household_id' => $household->id,
            'position_id' => $position->id,
            'source' => $data['source'] ?? 'manuelle',
        ]);
        return response()->json($dividend, 201);
    }
}
