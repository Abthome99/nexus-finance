<?php

namespace App\Modules\Subscriptions\Http\Controllers;

use App\Models\User;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Subscriptions\Services\SubscriptionService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SubscriptionController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly SubscriptionService $service,
    ) {}

    /** Souscriptions du foyer + échéances à venir (planned/overdue) et statut de paiement. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $subscriptions = Subscription::where('household_id', $household->id)->get();

        $data = $subscriptions->map(function (Subscription $s) {
            $occurrences = $s->occurrences()
                ->whereIn('status', ['planned', 'overdue', 'paid'])
                ->orderBy('due_date')
                ->get()
                ->map(fn (SubscriptionOccurrence $o) => [
                    'id' => $o->id,
                    'due_date' => $o->due_date?->format('Y-m-d'),
                    'amount' => (string) $o->amount,
                    'status' => $o->status,
                    'transaction_id' => $o->transaction_id,
                ]);

            return [
                'id' => $s->id,
                'name' => $s->name,
                'amount' => (string) $s->amount,
                'frequency' => $s->frequency,
                'first_charge' => $s->first_charge?->format('Y-m-d'),
                'status' => $s->status,
                'occurrences' => $occurrences,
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
            'amount' => ['required', 'numeric', 'min:0.01'],
            'frequency' => ['required', 'in:monthly,yearly,weekly'],
            'first_charge' => ['required', 'date'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'account_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $subscription = $this->service->create($household, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $subscription], 201);
    }

    /** Marquer une échéance payée : enregistre la dépense (rattachement bancaire d'abord, jamais de double). */
    public function markPaid(Request $request, string $occurrence): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $occ = SubscriptionOccurrence::where('subscription_occurrences.id', $occurrence)
            ->whereHas('subscription', fn ($q) => $q->where('household_id', $household->id))
            ->firstOrFail();

        $validated = $request->validate([
            'account_id' => ['nullable', 'uuid'],
        ]);

        try {
            $transaction = $this->service->markPaid($occ, $validated['account_id'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Échéance marquée payée.',
            'transaction_id' => $transaction->id,
        ], 200);
    }

    /** Modifier une souscription (nom, montant, fréquence, première facturation, compte,
     *  catégorie). Les échéances déjà payées ne sont JAMAIS réécrites : seule la
     *  souscription elle-même est corrigée (règle 6 — pas de double comptabilisation). */
    public function update(Request $request, string $subscription): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $subscription], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de souscription invalide.'], 422);
        }

        $existing = Subscription::query()
            ->where('household_id', $household->id)
            ->where('id', $subscription)
            ->firstOrFail(); // 404 si absent ou hors foyer (isolation — règle 3).

        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:150'],
            'amount'       => ['required', 'numeric', 'min:0.01'],
            'frequency'    => ['required', 'in:' . implode(',', Subscription::FREQUENCIES)],
            'first_charge' => ['required', 'date'],
            'due_day'      => ['nullable', 'integer', 'min:1', 'max:31'],
            'account_id'   => ['nullable', 'uuid'],
            'category'     => ['nullable', 'string', 'max:100'],
        ]);

        $existing->update([
            'name'         => $validated['name'],
            'amount'       => $validated['amount'],
            'frequency'    => $validated['frequency'],
            'first_charge' => $validated['first_charge'],
            'due_day'      => $validated['due_day'] ?? null,
            'account_id'   => $validated['account_id'] ?? null,
            'category'     => $validated['category'] ?? null,
        ]);

        return response()->json(['data' => $existing]);
    }

    /**
     * Supprimer une souscription : les échéances sont purgées en cascade (FK), MAIS les
     * transactions déjà créées pour des échéances payées ne sont jamais touchées (elles
     * vivent dans le module Transactions — règle 6, pas de suppression comptable cachée).
     * 404 si hors foyer (isolation — règle 3).
     */
    public function destroy(Request $request, string $subscription): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $subscription], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de souscription invalide.'], 422);
        }

        $existing = Subscription::query()
            ->where('household_id', $household->id)
            ->where('id', $subscription)
            ->firstOrFail();

        $existing->delete(); // Échéances en cascade (FK) ; transactions existantes préservées.

        return response()->json(['message' => 'Souscription supprimée.'], 200);
    }
}