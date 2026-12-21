<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Simulation;
use App\Services\AmortizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SimulationController extends Controller
{
    public function __construct(private AmortizationService $amort)
    {
    }

    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403,
            'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    /** Validation commune des paramètres d'un scénario de prêt. */
    private function validatedParams(Request $request): array
    {
        return $request->validate([
            'principal' => ['required', 'numeric', 'min:100', 'max:99999999'],
            'annual_rate_pct' => ['required', 'numeric', 'min:0', 'max:50'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'insurance_monthly' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'start_date' => ['nullable', 'date'],
            // Prépaiement facultatif (un seul palier par scénario).
            'lump_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lump_at_month' => ['nullable', 'integer', 'min:1', 'max:1200'],
        ], [
            'principal.min' => 'Le capital emprunté doit être d’au moins 100 €.',
            'duration_months.max' => 'Durée maximale : 100 ans (1 200 mois).',
        ]);
    }

    /** Calcul pur — ne persiste rien. Réponse : mensualité, totaux, comparaison avec/sans prépaiement, premieres lignes. */
    public function compute(Request $request)
    {
        $this->resolveHousehold($request); // isolation foyer même pour un calcul pur
        $v = $this->validatedParams($request);

        $principal = round((float) $v['principal'], 2);
        $rate = (float) $v['annual_rate_pct'];
        $months = max(1, (int) $v['duration_months']);
        $insurance = isset($v['insurance_monthly']) ? max(0.0, (float) $v['insurance_monthly']) : 0.0;

        // Référence standard : mensualité + intérêts du plan de base (moteur officiel).
        $monthlyPayment = round($this->amort->monthlyPayment($principal, $rate, $months), 2);
        $std = $this->amort->simulateEarlyPayoff($principal, $rate, $months);
        $totalInterest = (float) ($std['interest_standard'] ?? 0);

        // Prépaiement : même moteur, avec palier supplémentaire.
        $withPrepay = null;
        if (! empty($v['lump_amount']) && (float) $v['lump_amount'] > 0) {
            $atMonth = max(1, min($months - 1, (int) ($v['lump_at_month'] ?? 1)));
            $resP = $this->amort->simulateEarlyPayoff($principal, $rate, $months, 0.0, $atMonth, (float) $v['lump_amount']);
            $withPrepay = [
                'lump_amount' => round((float) $v['lump_amount'], 2),
                'lump_at_month' => $atMonth,
                // null si le palier ne suffit pas à clôturer le prêt.
                'final_months' => $resP['months_simulated'],
                'total_interest' => round((float) ($resP['interest_simulated'] ?? 0), 2),
                'interest_saved' => round((float) ($resP['interest_saved'] ?? 0), 2),
                'duration_saved_months' => $resP['months_simulated'] !== null ? max(0, $months - (int) $resP['months_simulated']) : null,
            ];
        }

        return response()->json([
            'params' => $v + ['insurance_monthly' => $insurance],
            'monthly_payment' => round($monthlyPayment + $insurance, 2), // avec assurance incluse
            'monthly_payment_excluding_insurance' => round($monthlyPayment, 2),
            'principal' => $principal,
            // Coût total réellement payé : mensualités + assurance sur toute la durée.
            'total_cost' => round(($monthlyPayment + $insurance) * $months, 2),
            'total_interest' => $totalInterest,
            'insurance_total' => round($insurance * $months, 2),
            'with_prepayment' => $withPrepay,
        ]);
    }

    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $rows = Simulation::where('household_id', $household->id)->orderByDesc('updated_at')->get();
        return response()->json(['simulations' => $rows]);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'params' => ['required', 'array'],
            'params.principal' => ['required', 'numeric', 'min:100'],
            'params.annual_rate_pct' => ['required', 'numeric', 'min:0', 'max:50'],
            'params.duration_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $sim = Simulation::create([
            'household_id' => $household->id,
            'name' => trim((string) $data['name']),
            'params' => $data['params'],
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json($sim, 201);
    }

    public function destroy(Request $request, Simulation $simulation)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $simulation->household_id === (string) $household->id, 403);
        $name = $simulation->name;
        $simulation->delete();
        return response()->json(['deleted' => true, 'message' => '« ' . $name . ' » supprimé.']);
    }
}