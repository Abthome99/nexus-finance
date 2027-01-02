<?php

namespace App\Modules\Transactions\Http\Controllers;

use App\Models\User;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Transactions\Services\TransactionService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Actions groupées sur les transactions (§4) + création multiple (§2).
 *
 * Règles absolues respectées :
 * - isolation foyer systématique (chaque transaction résolue dans le foyer courant, sinon 404) ;
 * - cohérence comptable §10 : changer le COMPTE d'une transaction passe par TransactionService::update
 *   (réécriture de l'écriture comptable, jamais de double comptage) ; la suppression passe par
 *   service->remove (soft delete + purge, restauration possible) ; catégorie/statut sont des libellés
 *   non comptables → mise à jour de colonne simple, sans toucher au journal ;
 * - garde UUID → 422 avant tout accès modèle (évite le 500 PostgreSQL sur id malformé).
 */
class TransactionBulkController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly TransactionService $service,
    ) {}

    /** Création multiple (§2) : tableau de transactions, chacune avec son écriture comptable équilibrée. */
    public function create(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'transactions' => ['required', 'array', 'min:1', 'max:200'],
            'transactions.*.type' => ['required', 'in:' . implode(',', Transaction::TYPES)],
            'transactions.*.amount' => ['required', 'numeric', 'min:0.01'],
            'transactions.*.account_id' => ['required', 'uuid'],
            'transactions.*.account_id_to' => ['nullable', 'uuid'],
            'transactions.*.entry_date' => ['required', 'date'],
            'transactions.*.description' => ['nullable', 'string', 'max:500'],
            'transactions.*.category' => ['nullable', 'string', 'max:100'],
            'transactions.*.payment_method' => ['nullable', 'string', 'max:30'],
            'transactions.*.status' => ['nullable', 'in:validee,a_valider'],
            'transactions.*.notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $created = 0;
        $errors = [];
        foreach ($validated['transactions'] as $index => $item) {
            try {
                $this->service->create($household, $item);
                $created++;
            } catch (InvalidArgumentException $e) {
                $errors[] = ['index' => $index, 'message' => $e->getMessage()];
            }
        }

        return response()->json(['data' => ['created' => $created, 'failed' => count($errors), 'errors' => $errors]], $created > 0 ? 201 : 422);
    }

    /** Changer la catégorie de plusieurs transactions (§4) — libellé non comptable, simple colonne. */
    public function category(Request $request): \Illuminate\Http\JsonResponse
    {
        return $this->bulkUpdateColumn($request, 'category', ['required', 'string', 'max:100']);
    }

    /** Valider / dévalider plusieurs transactions (§4) — workflow informatif, sans impact comptable. */
    public function status(Request $request): \Illuminate\Http\JsonResponse
    {
        return $this->bulkUpdateColumn($request, 'status', ['required', 'in:validee,a_valider']);
    }

    /** Changer le compte de plusieurs transactions (§4) — passed par le service (réécriture comptable §10). */
    public function account(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $ids = $this->resolveIds($request);
        if ($ids === null) {
            return response()->json(['message' => 'Identifiants invalides.'], 422);
        }
        $validated = $request->validate(['account_id' => ['required', 'uuid']]);
        $accountId = $validated['account_id'];

        // Le compte de destination doit appartenir au foyer (sinon le service refusera).
        $updated = 0;
        $errors = [];
        foreach ($this->transactionsOf($household, $ids) as $transaction) {
            try {
                $data = [
                    'type' => $transaction->type,
                    'amount' => (string) $transaction->amount,
                    'account_id' => $accountId,
                    'account_id_to' => $transaction->type === 'virement' ? $transaction->account_id_to : null,
                    'entry_date' => $transaction->entry_date?->toDateString(),
                    'description' => $transaction->description,
                    'category' => $transaction->category,
                    'payment_method' => $transaction->payment_method,
                    'status' => $transaction->status,
                    'payment_stage' => $transaction->payment_stage,
                    'notes' => $transaction->notes,
                ];
                $this->service->update($household, $transaction, $data);
                $updated++;
            } catch (InvalidArgumentException $e) {
                $errors[] = ['id' => $transaction->id, 'message' => $e->getMessage()];
            }
        }

        return response()->json(['data' => ['updated' => $updated, 'failed' => count($errors), 'errors' => $errors]]);
    }

    /** Suppression groupée (§4) — soft delete + purge comptable via le service ; restauration possible. */
    public function destroy(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $ids = $this->resolveIds($request);
        if ($ids === null) {
            return response()->json(['message' => 'Identifiants invalides.'], 422);
        }

        $deleted = 0;
        foreach ($this->transactionsOf($household, $ids) as $transaction) {
            $this->service->remove($household, $transaction);
            $deleted++;
        }

        return response()->json(['data' => ['deleted' => $deleted]]);
    }

    /** Mise à jour de colonne simple (catégorie/statut) — sans toucher au journal (§10 préservé). */
    private function bulkUpdateColumn(Request $request, string $column, array $rules): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $ids = $this->resolveIds($request);
        if ($ids === null) {
            return response()->json(['message' => 'Identifiants invalides.'], 422);
        }
        $validated = $request->validate([$column => $rules]);

        $updated = 0;
        foreach ($this->transactionsOf($household, $ids) as $transaction) {
            $transaction->update([$column => $validated[$column]]);
            $updated++;
        }

        return response()->json(['data' => ['updated' => $updated]]);
    }

    /** Valide + déduplique la liste d'identifiants uuid ; null si au moins un id malformé. */
    private function resolveIds(Request $request): ?array
    {
        $ids = $request->input('ids', []);
        if (!is_array($ids) || count($ids) === 0 || count($ids) > 500) {
            return null;
        }
        foreach ($ids as $id) {
            if (!Str::isUuid((string) $id)) {
                return null; // id malformé → 422 propre, jamais de 500 PostgreSQL.
            }
        }

        return array_values(array_unique($ids));
    }

    /** Transactions du foyer pour ces identifiants (isolation garantie ; hors foyer ignorées). */
    private function transactionsOf(\App\Modules\Workspaces\Models\Household $household, array $ids)
    {
        return Transaction::query()
            ->where('household_id', $household->id)
            ->whereIn('id', $ids)
            ->get();
    }
}