<?php

namespace App\Modules\Forecasts\Http\Controllers;

use App\Models\User;
use App\Modules\Forecasts\Models\DetectedRecurrence;
use App\Modules\Forecasts\Services\RecurrenceDetectionService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Récurrences détectées (§4) — consultation, confirmation, édition et suppression.
 *
 * Règle absolue : aucune de ces actions ne crée d'opération bancaire réelle. Confirmer/ignorer
 * ne fait que changer le STATUT d'une détection (estimation vs validée par l'utilisateur). La
 * suppression est SOFT (restauration possible — protection contre les erreurs de manipulation).
 * Isolation foyer systématique ; garde UUID → 422 avant tout accès modèle.
 */
class RecurrenceController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly RecurrenceDetectionService $detection,
    ) {}

    /** Déclenche la détection des récurrences sur l'historique réel (idempotente : upsert par signature). */
    public function detect(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $result = $this->detection->detect($household);

        return response()->json(['data' => $result]);
    }

    /** Liste des récurrences détectées (filtrable par statut). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(DetectedRecurrence::STATUSES)],
        ]);

        $query = DetectedRecurrence::query()->where('household_id', $household->id);
        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $items = $query->orderByDesc('confidence')->orderBy('next_expected_date')->get()->map(fn (DetectedRecurrence $r): array => [
            'id' => $r->id,
            'kind' => $r->kind,
            'category' => $r->category,
            'description' => $r->description,
            'amount' => (string) $r->amount,
            'frequency' => $r->frequency,
            'interval_days' => $r->interval_days,
            'status' => $r->status,
            'next_expected_date' => $r->next_expected_date?->format('Y-m-d'),
            'occurrences_count' => $r->occurrences_count,
            'confidence' => $r->confidence !== null ? (string) $r->confidence : null,
        ]);

        return response()->json(['data' => $items]);
    }

    /** Confirmation / édition d'une récurrence détectée — ne crée JAMAIS de transaction. */
    public function update(Request $request, string $recurrence): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        if (! Str::isUuid($recurrence)) {
            return response()->json(['message' => 'Identifiant invalide'], 422);
        }

        $found = DetectedRecurrence::query()
            ->where('household_id', $household->id)
            ->where('id', $recurrence)
            ->firstOrFail();

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(DetectedRecurrence::STATUSES)],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'category' => ['nullable', 'string', 'max:100'],
            'frequency' => ['nullable', Rule::in(DetectedRecurrence::FREQUENCIES)],
            'next_expected_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $found->update(array_filter([
            'user_id' => $user->id,
            'status' => $validated['status'] ?? null,
            'amount' => isset($validated['amount']) ? (string) $validated['amount'] : null,
            'category' => $validated['category'] ?? null,
            'frequency' => $validated['frequency'] ?? null,
            'next_expected_date' => $validated['next_expected_date'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ], fn ($v) => $v !== null));

        return response()->json(['data' => ['updated' => true, 'status' => $found->status]]);
    }

    /** Suppression SOFT (corbeille) — restauration possible ; confirmation côté client. */
    public function destroy(Request $request, string $recurrence): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        if (! Str::isUuid($recurrence)) {
            return response()->json(['message' => 'Identifiant invalide'], 422);
        }

        $found = DetectedRecurrence::query()
            ->where('household_id', $household->id)
            ->where('id', $recurrence)
            ->firstOrFail();

        $found->delete(); // SoftDeletes → ligne conservée, restaurable.

        return response()->json(['data' => ['deleted' => true]]);
    }
}