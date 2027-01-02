<?php

namespace App\Modules\Transactions\Http\Controllers;

use App\Models\User;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Transactions\Services\TransactionService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class TransactionController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly TransactionService $service,
    ) {}

    /** Liste des transactions du foyer (isolation garantie). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        // Filtre optionnel project_id : historique financier d'un projet (§4A volet 7).
        $query = Transaction::query()->where('household_id', $household->id);
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->query('project_id'));
        }

        $transactions = $query
            ->orderBy('entry_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => $transactions]);
    }

    /** Créer une transaction — écriture comptable équilibrée générée automatiquement. */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'type'          => ['required', 'in:'.implode(',', Transaction::TYPES)],
            'amount'        => ['required', 'numeric', 'min:0.01'],
            'account_id'    => ['required', 'uuid'],
            'account_id_to' => ['nullable', 'uuid'],
            'entry_date'    => ['required', 'date'],
            'description'   => ['nullable', 'string', 'max:500'],
            'category'      => ['nullable', 'string', 'max:100'],
            'source'        => ['nullable', 'string', 'max:30'],
            'project_id'    => ['nullable', 'uuid'], // rattachement projet (§4A volet 7) — appartenance au foyer vérifiée par le service
            'payment_stage' => ['nullable', 'in:' . implode(',', Transaction::PAYMENT_STAGES)], // acompte|solde (§4A volet 7)
        ]);

        try {
            $transaction = $this->service->create($household, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $transaction], 201);
    }

    /**
     * Modifier une transaction (montant, date, libellé, catégorie, compte, type, notes…) :
     * l'écriture comptable est remplacée (jamais de double comptage) et les soldes/statistiques
     * se recalculent automatiquement. La source d'origine (import compris) est conservée.
     */
    public function update(Request $request, string $transaction): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        // Identifiant malformed → 422 AVANT toute requête SQL (colonne uuid : une chaîne
        // invalide ferait planer PostgreSQL en 500 au lieu d'une réponse propre).
        $idCheck = Validator::make(['id' => $transaction], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de transaction invalide.'], 422);
        }

        $existing = Transaction::query()
            ->where('household_id', $household->id)
            ->where('id', $transaction)
            ->firstOrFail(); // 404 si absent ou hors foyer (isolation — règle 3).

        $validated = $request->validate([
            'type'          => ['required', 'in:'.implode(',', Transaction::TYPES)],
            'amount'        => ['required', 'numeric', 'min:0.01'],
            'account_id'    => ['required', 'uuid'],
            'account_id_to' => ['nullable', 'uuid'],
            'entry_date'    => ['required', 'date'],
            'description'   => ['nullable', 'string', 'max:500'],
            'category'      => ['nullable', 'string', 'max:100'],
            'notes'         => ['nullable', 'string', 'max:5000'],
            'project_id'    => ['nullable', 'uuid'], // appartenance au foyer vérifiée par le service
            'payment_stage' => ['nullable', 'in:' . implode(',', Transaction::PAYMENT_STAGES)],
        ]);

        try {
            $updated = $this->service->update($household, $existing, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    /**
     * Supprimer une transaction — soft delete + purge de son écriture comptable :
     * soldes, revenus/dépenses et statistiques se mettent à jour immédiatement ;
     * la restauration reste possible (POST /transactions/{id}/restore).
     */
    public function destroy(Request $request, string $transaction): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = Validator::make(['id' => $transaction], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de transaction invalide.'], 422);
        }

        $existing = Transaction::query()
            ->where('household_id', $household->id)
            ->where('id', $transaction)
            ->firstOrFail(); // Déjà supprimée ou hors foyer → 404 (protection anti double-suppression).

        $this->service->remove($household, $existing);

        return response()->json(['message' => 'Transaction supprimée — restauration possible via POST /transactions/{id}/restore.']);
    }

    /** Restaurer une transaction supprimée : écriture comptable recreée à l'identique. */
    public function restore(Request $request, string $transaction): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = Validator::make(['id' => $transaction], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de transaction invalide.'], 422);
        }

        $existing = Transaction::withTrashed()
            ->where('household_id', $household->id)
            ->where('id', $transaction)
            ->firstOrFail(); // 404 si hors foyer (isolation — règle 3).

        if (!$existing->trashed()) {
            return response()->json(['message' => 'Cette transaction n’est pas supprimée.'], 422);
        }

        try {
            $restored = $this->service->restoreTransaction($household, $existing);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $restored]);
    }

    /** Corbeille : transactions supprimées du foyer (restauration possible). */
    public function trash(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $transactions = Transaction::onlyTrashed()
            ->where('household_id', $household->id)
            ->orderBy('deleted_at', 'desc')
            ->get();

        return response()->json(['data' => $transactions]);
    }
}