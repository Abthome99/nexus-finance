<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Loan;
use App\Services\AmortizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoansController extends Controller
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
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    private function loanRules(bool $create): array
    {
        return [
            'name' => ($create ? 'required' : 'sometimes|required') . '|string|max:150',
            'lender' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'in:pret_immobilier,credit_auto,credit_conso,autre'],
            'principal' => ($create ? 'required' : 'sometimes|required') . '|numeric|min:0.01',
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'duration_months' => ($create ? 'required' : 'sometimes|required') . '|integer|min:1|max:1200',
            'start_date' => ['nullable', 'date'],
            'monthly_payment' => ['nullable', 'numeric', 'min:0'],
            'insurance_monthly' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'status' => ['nullable', 'in:active,closed'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);
        return Loan::where('household_id', $household->id)->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $data = $request->validate($this->loanRules(true));

        $loan = Loan::create($data + [
            'household_id' => $household->id,
            'type' => $data['type'] ?? 'autre',
            'insurance_monthly' => (float) ($data['insurance_monthly'] ?? 0),
        ]);

        return response()->json(array_merge($loan->toArray(), $this->computedBlock($loan)), 201);
    }

    public function update(Request $request, Loan $loan)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($loan->household_id === $household->id, 403);

        $data = $request->validate($this->loanRules(false));
        $loan->update(array_filter($data, fn ($v) => $v !== null));

        return response()->json(array_merge($loan->fresh()->toArray(), $this->computedBlock($loan->fresh())));
    }

    public function destroy(Request $request, Loan $loan)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($loan->household_id === $household->id, 403);
        $loan->delete();
        return response()->json(['deleted' => true], 200);
    }

    /** Échéancier complet + synthèse (mensualité, intérêts totaux, coût total). */
    public function schedule(Request $request, Loan $loan)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($loan->household_id === $household->id, 403);

        $rows = $this->amort->schedule(
            (float) $loan->principal,
            (float) ($loan->interest_rate ?? 0),
            (int) $loan->duration_months,
            $loan->start_date?->format('Y-m-d'),
        );

        return response()->json(array_merge([
            'loan' => $loan,
            'monthly_payment' => $this->amort->monthlyPayment((float) $loan->principal, (float) ($loan->interest_rate ?? 0), (int) $loan->duration_months),
            'schedule' => $rows,
        ], $this->computedBlock($loan)));
    }

    /** Simulation de remboursement anticipé (monthly_extra et/ou versement ponctuel). */
    public function simulate(Request $request, Loan $loan)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($loan->household_id === $household->id, 403);

        $data = $request->validate([
            'extra_monthly' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'lump_at_month' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'lump_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        return $this->amort->simulateEarlyPayoff(
            (float) $loan->principal,
            (float) ($loan->interest_rate ?? 0),
            (int) $loan->duration_months,
            (float) ($data['extra_monthly'] ?? 0),
            isset($data['lump_at_month']) && $data['lump_at_month'] !== null ? (int) $data['lump_at_month'] : null,
            (float) ($data['lump_amount'] ?? 0),
        );
    }

    /** Bloc calculé commun (montants dérivés, jamais inventés). */
    private function computedBlock(Loan $loan): array
    {
        $monthly = $this->amort->monthlyPayment((float) $loan->principal, (float) ($loan->interest_rate ?? 0), (int) $loan->duration_months);
        $totalWithInsurance = round($monthly + (float) ($loan->insurance_monthly ?? 0), 2);
        $std = $this->amort->schedule((float) $loan->principal, (float) ($loan->interest_rate ?? 0), (int) $loan->duration_months);
        $interestTotal = $std !== [] ? (float) end($std)['cumulative_interest'] : 0.0;

        return [
            'computed_monthly' => $monthly,
            'monthly_with_insurance' => $totalWithInsurance,
            'insurance_monthly' => (float) ($loan->insurance_monthly ?? 0),
            'interest_total' => round($interestTotal, 2),
            'total_cost' => round((float) $loan->principal + $interestTotal, 2),
        ];
    }
}
