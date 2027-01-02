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
}