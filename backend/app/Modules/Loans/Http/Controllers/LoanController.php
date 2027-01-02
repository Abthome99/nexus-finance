<?php

namespace App\Modules\Loans\Http\Controllers;

use App\Models\User;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Services\AmortizationService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class LoanController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly AmortizationService $amortization,
    ) {}

    /** Crédits du foyer : mensualité, capital restant dû, prochaine échéance, coût total. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $loans = Loan::where('household_id', $household->id)->orderBy('start_date')->get();

        $data = $loans->map(function (Loan $loan) {
            return [
                'id' => $loan->id,
                'name' => $loan->name,
                'type' => $loan->type,
                'capital_initial' => (string) $loan->capital_initial,
                'interest_rate' => (string) $loan->interest_rate,
                'duration_months' => $loan->duration_months,
                'status' => $loan->status,
                'monthly_payment' => $this->amortization->monthlyPayment($loan),
                'remaining_capital' => $this->amortization->remainingCapital($loan),
                'next_due_date' => $this->amortization->nextDueDate($loan),
                'total_cost' => $this->amortization->totalCost($loan),
            ];
        })->values();

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:'.implode(',', Loan::TYPES)],
            'capital_initial' => ['required', 'numeric', 'min:0.01'],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'insurance_monthly' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['required', 'date'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'status' => ['nullable', 'in:active,closed'],
        ]);

        try {
            $loan = Loan::create([
                'household_id' => $household->id,
                'name' => $validated['name'],
                'type' => $validated['type'],
                'capital_initial' => $validated['capital_initial'],
                'interest_rate' => $validated['interest_rate'],
                'duration_months' => $validated['duration_months'],
                'insurance_monthly' => $validated['insurance_monthly'] ?? 0,
                'start_date' => $validated['start_date'],
                'due_day' => $validated['due_day'] ?? null,
                'status' => $validated['status'] ?? 'active',
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $loan], 201);
    }

    /** Échéancier complet d'un crédit (amortissement mois par mois). */
    public function show(Request $request, string $loan): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $loanModel = Loan::where('id', $loan)
            ->where('household_id', $household->id)
            ->firstOrFail();

        try {
            $schedule = $this->amortization->schedule($loanModel);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => $loanModel,
            'schedule' => $schedule,
            'total_cost' => $this->amortization->totalCost($loanModel),
        ]);
    }

    /** Modifier un crédit (nom, type, capital, taux, durée, assurance, date de début,
     *  jour de débit, statut). L'amortissement est recalculé à la demande — aucune donnée
     *  n'est dupliquée ni perdue (règle 6). */
    public function update(Request $request, string $loan): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $loan], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de crédit invalide.'], 422);
        }

        $existing = Loan::query()
            ->where('household_id', $household->id)
            ->where('id', $loan)
            ->firstOrFail(); // 404 si absent ou hors foyer (isolation — règle 3).

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:'.implode(',', Loan::TYPES)],
            'capital_initial' => ['required', 'numeric', 'min:0.01'],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'insurance_monthly' => ['nullable', 'numeric', 'min:0'],
            'start_date' => ['required', 'date'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'status' => ['nullable', 'in:' . implode(',', Loan::STATUSES)],
        ]);

        $existing->update([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'capital_initial' => $validated['capital_initial'],
            'interest_rate' => $validated['interest_rate'],
            'duration_months' => $validated['duration_months'],
            'insurance_monthly' => $validated['insurance_monthly'] ?? 0,
            'start_date' => $validated['start_date'],
            'due_day' => $validated['due_day'] ?? null,
            'status' => $validated['status'] ?? $existing->status,
        ]);

        return response()->json(['data' => $existing]);
    }

    /** Supprimer un crédit — ligne de suivi patrimonial, aucune écriture comptable dédiée :
     *  suppression sans risque pour les soldes (règle 6). 404 si hors foyer. */
    public function destroy(Request $request, string $loan): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $loan], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de crédit invalide.'], 422);
        }

        $existing = Loan::query()
            ->where('household_id', $household->id)
            ->where('id', $loan)
            ->firstOrFail();

        $existing->delete();

        return response()->json(['message' => 'Crédit supprimé.'], 200);
    }
}