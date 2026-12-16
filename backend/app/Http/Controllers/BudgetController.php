<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Household;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BudgetController extends Controller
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

    /** Budgets du foyer avec consommation calculée sur la période + niveau d'alerte. */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $from = $request->input('period_start');
        $to = $request->input('period_end');

        $data = $household->budgets()->get()->map(function (Budget $b) use ($household, $from, $to) {
            $start = $from ?? $b->period_start;
            $end = $to ?? $b->period_end;

            // Dépenses réelles de la période (transactions postées uniquement).
            $query = $household->transactions()
                ->where('status', 'posted')
                ->where('type', 'expense')
                ->whereBetween('date', [$start, $end]);

            if ($b->category_id) {
                $query->where('category_id', $b->category_id);
            }

            $consumed = (float) $query->sum('amount');

            $alert = null;
            $shouldAlert = $b->shouldAlert($consumed, $alert);

            return [
                'id' => $b->id,
                'category_id' => $b->category_id,
                'period_start' => $b->period_start,
                'period_end' => $b->period_end,
                'amount_limit' => (float) $b->amount_limit,
                'warn_at_percent' => (float) $b->warn_at_percent,
                'consumed' => round($consumed, 2),
                'percent' => $b->amount_limit > 0 ? round($consumed / (float) $b->amount_limit * 100) : 0,
                'alert_level' => $shouldAlert ? $alert['level'] : null,
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'category_id' => 'nullable|uuid|exists:categories,id',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'amount_limit' => 'required|numeric|min:0.01',
            'warn_at_percent' => 'nullable|numeric|between:1,100',
        ]);

        if (! empty($data['category_id'])) {
            abort_unless(
                \App\Models\Category::where('id', $data['category_id'])->where('household_id', $household->id)->exists(),
                403, 'Catégorie hors foyer.'
            );
        }

        $budget = $household->budgets()->create($data + ['warn_at_percent' => $data['warn_at_percent'] ?? 80]);

        return response()->json($budget, 201);
    }

    public function update(Request $request, Budget $budget)
    {
        abort_unless($budget->household_id === Auth::user()->memberships()->where('household_id', $budget->household_id)->value('household_id'), 403);

        $data = $request->validate([
            'category_id' => 'nullable|uuid',
            'period_start' => 'sometimes|date',
            'period_end' => 'sometimes|date',
            'amount_limit' => 'sometimes|numeric|min:0.01',
            'warn_at_percent' => 'sometimes|numeric|between:1,100',
        ]);

        $budget->update($data);
        return response()->json($budget->fresh());
    }

    public function destroy(Request $request, Budget $budget)
    {
        abort_unless($budget->household_id === Auth::user()->memberships()->where('household_id', $budget->household_id)->value('household_id'), 403);
        $budget->delete();
        return response()->noContent();
    }
}
