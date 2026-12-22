<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Loan;
use App\Models\Subscription;
use App\Services\AmortizationService;
use App\Services\LoanChargeSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoansController extends Controller
{
    public function __construct(
        private AmortizationService $amort,
        private LoanChargeSyncService $chargeSync,
    ) {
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
            'due_day' => ['nullable', 'integer', 'between:1,31'],
            'status' => ['nullable', 'in:active,closed'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);
        // Chaque prêt est renvoyé avec son bloc calculé complet (mensualité réelle,
        // capital restant, échéances écoulées/restantes depuis la VRAIE date de souscription).
        $loans = Loan::where('household_id', $household->id)->orderBy('name')->get();
        return response()->json(
            array_map(fn (Loan $l) => array_merge($l->toArray(), $this->computedBlock($l)), $loans->all())
        );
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
    /** Délègue au service dédié — source unique de vérité pour crédit → charge fixe. */
    /** Détail d'un prêt : données brutes + bloc calculé complet (capital restant dû, prochaine échéance…). */
    public function show(Request $request, Loan $loan)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $loan->household_id === (string) $household->id, 403);

        return response()->json(array_merge($loan->toArray(), $this->computedBlock($loan)));
    }

    private function syncSubscription(Loan $loan): void
    {
        $this->chargeSync->sync($loan);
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
        $principal = (float) $loan->principal;
        $ratePct = (float) ($loan->interest_rate ?? 0);
        $months = max(1, (int) $loan->duration_months);
        $startDate = $loan->start_date?->format('Y-m-d');

        $monthlyComputed = $this->amort->monthlyPayment($principal, $ratePct, $months);
        // Montant contractuel prioritaire s'il est renseigné, sinon mensualité d'annuité.
        $effectiveMonthly = ($loan->monthly_payment !== null && (float) $loan->monthly_payment > 0)
            ? (float) $loan->monthly_payment
            : $monthlyComputed;

        // Échéancier daté depuis la VRAIE date de souscription (crédits anciens gérés).
        $rows = $startDate !== null
            ? $this->amort->schedule($principal, $ratePct, $months, $startDate)
            : [];

        $today = now()->format('Y-m-d');
        $paymentsMade = 0;
        $capitalRemaining = $principal;
        foreach ($rows as $row) {
            if ($row['date'] !== '' && $row['date'] <= $today) {
                $paymentsMade++;
                $capitalRemaining = (float) $row['balance_end'];
            }
        }

        // Prochaine échéance : première date future de l'échéancier daté.
        $nextDue = null;
        foreach ($rows as $row) {
            if ($row['date'] !== '' && $row['date'] > $today) { $nextDue = $row['date']; break; }
        }

        $interestTotal = $rows !== [] ? (float) end($rows)['cumulative_interest'] : 0.0;

        return [
            'computed_monthly' => $monthlyComputed,
            'effective_monthly' => round($effectiveMonthly, 2),
            'monthly_with_insurance' => round($effectiveMonthly + (float) ($loan->insurance_monthly ?? 0), 2),
            'insurance_monthly' => (float) ($loan->insurance_monthly ?? 0),
            'interest_total' => round($interestTotal, 2),
            'total_cost' => round($principal + $interestTotal, 2),
            'payments_made' => $paymentsMade,
            'capital_remaining' => round(max(0, $capitalRemaining), 2),
            'months_remaining' => max(0, $months - $paymentsMade),
            'next_due_date' => $nextDue,
        ];
    }
}
