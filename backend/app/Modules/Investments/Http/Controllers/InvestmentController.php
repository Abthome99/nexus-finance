<?php

namespace App\Modules\Investments\Http\Controllers;

use App\Models\User;
use App\Modules\Investments\Models\InvestmentPosition;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class InvestmentController
{
    public function __construct(private readonly HouseholdResolver $resolver) {}

    /** Portefeuille : positions, valorisation (source tracée), plus/moins-values — jamais de cotation inventée. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $positions = InvestmentPosition::where('household_id', $household->id)->orderBy('symbol')->get();

        $totalAcquisition = '0';
        $totalValuation = '0';
        $hasValuation = false;

        $data = $positions->map(function (InvestmentPosition $p) use (&$totalAcquisition, &$totalValuation, &$hasValuation) {
            $acq = bcmul((string) $p->quantity, (string) $p->acquisition_price, 4);
            $totalAcquisition = bcadd($totalAcquisition, $acq, 4);

            $valuation = null;
            $plValue = null;
            if ($p->current_value_per_unit !== null) {
                $hasValuation = true;
                $valuation = bcmul((string) $p->quantity, (string) $p->current_value_per_unit, 4);
                $plValue = bcsub($valuation, $acq, 4);
                $totalValuation = bcadd($totalValuation, $valuation, 4);
            }

            return [
                'id' => $p->id,
                'symbol' => $p->symbol,
                'name' => $p->name,
                'kind' => $p->kind,
                'quantity' => (string) $p->quantity,
                'acquisition_price' => (string) $p->acquisition_price,
                'acquisition_cost' => $acq,
                'current_value_per_unit' => $p->current_value_per_unit !== null ? (string) $p->current_value_per_unit : null,
                'valuation' => $valuation,
                'pl_value' => $plValue, // plus-value (peut être négative) — uniquement si valorisation disponible
                'valuation_source' => $p->valuation_source,
                'valuation_date' => $p->valuation_date?->format('Y-m-d'),
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'total_acquisition' => $totalAcquisition,
            'total_valuation' => $hasValuation ? $totalValuation : null, // null = pas de valorisation, jamais inventée
            'valuation_available' => $hasValuation,
        ]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'symbol' => ['required', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:150'],
            'kind' => ['required', 'in:'.implode(',', InvestmentPosition::KINDS)],
            'quantity' => ['required', 'numeric', 'min:0.000001'],
            'acquisition_price' => ['required', 'numeric', 'min:0.01'],
            'acquisition_date' => ['nullable', 'date'],
            'valuation_source' => ['required', 'in:'.implode(',', InvestmentPosition::SOURCES)],
            'current_value_per_unit' => ['nullable', 'numeric', 'min:0'],
            'valuation_date' => ['nullable', 'date'],
        ]);

        $position = InvestmentPosition::create([
            'household_id' => $household->id,
            'symbol' => strtoupper($validated['symbol']),
            'name' => $validated['name'] ?? null,
            'kind' => $validated['kind'],
            'quantity' => $validated['quantity'],
            'acquisition_price' => $validated['acquisition_price'],
            'acquisition_date' => $validated['acquisition_date'] ?? null,
            'valuation_source' => $validated['valuation_source'],
            'current_value_per_unit' => $validated['current_value_per_unit'] ?? null,
            'valuation_date' => $validated['valuation_date'] ?? null,
        ]);

        return response()->json(['data' => $position], 201);
    }
}