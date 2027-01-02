<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Models\User;
use App\Modules\Reports\Models\ReportHistory;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Historique des rapports générés (§6) — traçabilité et re-téléchargement.
 * Isolation foyer systématique ; suppression SOFT (restauration possible — protection contre
 * les erreurs de manipulation, exigence du cahier des charges) ; identification date + période.
 */
class ReportHistoryController
{
    public function __construct(private readonly HouseholdResolver $resolver) {}

    /** Liste des rapports du foyer (récents d'abord) : titre, type, période, format, date de création. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $histories = ReportHistory::query()
            ->where('household_id', $household->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ReportHistory $h): array => [
                'id' => $h->id,
                'title' => $h->title,
                'kind' => $h->kind,
                'period_from' => $h->period_from?->format('Y-m-d'),
                'period_to' => $h->period_to?->format('Y-m-d'),
                'format' => $h->format,
                'filters' => $h->filters,
                'created_at' => $h->created_at?->format('Y-m-d H:i'),
            ]);

        return response()->json(['data' => $histories]);
    }

    /** Enregistre un rapport généré (aperçu ou export) pour traçabilité + re-téléchargement. */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(ReportHistory::KINDS)],
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date'],
            'format' => ['nullable', 'in:csv,xlsx,pdf'],
            'filters' => ['nullable', 'array'],
        ]);

        $history = ReportHistory::create([
            'household_id' => $household->id,
            'user_id' => $user->id,
            'title' => $validated['title'],
            'kind' => $validated['kind'],
            'period_from' => $validated['period_from'] ?? null,
            'period_to' => $validated['period_to'] ?? null,
            'format' => $validated['format'] ?? null,
            'filters' => $validated['filters'] ?? [],
        ]);

        return response()->json(['data' => ['id' => $history->id]], 201);
    }

    /** Consultation d'un rapport précis (métadonnées + filtres pour re-téléchargement). */
    public function show(Request $request, string $history): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        // Garde UUID → 422 avant firstOrFail (évite le 500 SQLSTATE sur identifiant non-uuid).
        if (! \Illuminate\Support\Str::isUuid($history)) {
            return response()->json(['message' => 'Identifiant invalide'], 422);
        }

        $found = ReportHistory::query()
            ->where('household_id', $household->id)
            ->where('id', $history)
            ->firstOrFail();

        return response()->json([
            'data' => [
                'id' => $found->id,
                'title' => $found->title,
                'kind' => $found->kind,
                'period_from' => $found->period_from?->format('Y-m-d'),
                'period_to' => $found->period_to?->format('Y-m-d'),
                'format' => $found->format,
                'filters' => $found->filters,
                'created_at' => $found->created_at?->format('Y-m-d H:i'),
            ],
        ]);
    }

    /** Suppression SOFT (corbeille) — restauration possible ; confirmation côté client. */
    public function destroy(Request $request, string $history): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        if (! \Illuminate\Support\Str::isUuid($history)) {
            return response()->json(['message' => 'Identifiant invalide'], 422);
        }

        $found = ReportHistory::query()
            ->where('household_id', $household->id)
            ->where('id', $history)
            ->firstOrFail();

        $found->delete(); // SoftDeletes → ligne conservée, restaurable.

        return response()->json(['data' => ['deleted' => true]]);
    }
}