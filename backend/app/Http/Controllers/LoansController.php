<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Loan;
use App\Models\Subscription;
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

        // Synchronisation automatique : le crédit devient une charge du mois.
        $this->syncSubscription($loan);

        return response()->json(array_merge($loan->toArray(), $this->computedBlock($loan)), 201);
    }

    public function update(Request $request, Loan $loan)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($loan->household_id === $household->id, 403);

        $data = $request->validate($this->loanRules(false));
        $loan->update(array_filter($data, fn ($v) => $v !== null));
        $loan = $loan->fresh();

        // La charge liée est mise à jour (montant, statut) — ou créée si absente.
        $this->syncSubscription($loan);

        return response()->json(array_merge($loan->toArray(), $this->computedBlock($loan)));
    }

    public function destroy(Request $request, Loan $loan)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($loan->household_id === $household->id, 403);

        // Suppression de la charge récurrente liée (confirmée côté UI).
        if ($loan->subscription_id && Subscription::where('id', $loan->subscription_id)->exists()) {
            Subscription::find($loan->subscription_id)?->delete();
        }

        $loan->delete();
        return response()->json(['deleted' => true], 200);
    }

    /**
     * Synchronise la charge récurrente du foyer pour ce prêt :
     * - actif   → crée ou met à jour une « Charge fixe » mensuelle (montant = mensualité + assurance)
     * - clos/prépayé → archive la charge liée (disparaît des totaux actifs, historique conservé)
     */
    private function syncSubscription(Loan $loan): void
    {
        $monthly = $loan->monthly_payment !== null
            ? (float) $loan->monthly_payment
            : $this->amort->monthlyPayment((float) $loan->principal, (float) ($loan->interest_rate ?? 0), (int) $loan->duration_months);
        $amount = round($monthly + (float) ($loan->insurance_monthly ?? 0), 2);

        if ($loan->status !== 'active') {
            if ($loan->subscription_id) {
                Subscription::where('id', $loan->subscription_id)
                    ->where('household_id', $loan->household_id)
                    ->update(['status' => Subscription::STATUS_ARCHIVED]);
            }
            return;
        }

        if ($loan->subscription_id) {
            Subscription::where('id', $loan->subscription_id)
                ->where('household_id', $loan->household_id)
                ->update([
                    'name' => 'Crédit — ' . $loan->name,
                    'amount' => $amount,
                    'status' => Subscription::STATUS_ACTIVE,
                ]);
            return;
        }

        // Prochaine échéance : start_date sinon aujourd'hui, puis on avance d'un mois
        // jusqu'à tomber sur une date future (règle simple et prévisible).
        $due = new \DateTimeImmutable($loan->start_date?->format('Y-m-d') ?? 'today');
        $guard = 0;
        while ($due < new \DateTimeImmutable('today') && $guard < 372) {
            $due = $due->modify('+1 month');
            $guard++;
        }

        $subscription = Subscription::create([
            'household_id' => $loan->household_id,
            'name' => 'Crédit — ' . $loan->name,
            'kind' => Subscription::KIND_CHARGE,
            'frequency' => 'monthly',
            'amount' => $amount,
            'currency' => 'EUR',
            'status' => Subscription::STATUS_ACTIVE,
            'first_charge' => $due->format('Y-m-d'),
            'next_due_date' => $due->format('Y-m-d'),
            'notes' => 'Géré automatiquement depuis le module Crédits (prêt #' . $loan->id . ').',
        ]);

        $loan->update(['subscription_id' => $subscription->id]);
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
