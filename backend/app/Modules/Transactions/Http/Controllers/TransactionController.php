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

    /** Liste des transactions du foyer — filtres combinables, recherche, tri et pagination optionnelle (§5). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $query = $this->applyFilters(Transaction::query(), $request, $household);

        // Tri whitelisté (anti-injection) : date | montant | catégorie | type (§1).
        $sortMap = ['date' => 'entry_date', 'amount' => 'amount', 'category' => 'category', 'type' => 'type'];
        $sort = (string) $request->query('sort', '');
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        if (isset($sortMap[$sort])) {
            $query->orderBy($sortMap[$sort], $dir);
            if ($sort !== 'date') {
                $query->orderBy('entry_date', 'desc'); // départage lisible
            }
        } else {
            $query->orderBy('entry_date', 'desc')->orderBy('created_at', 'desc');
        }

        // Pagination optionnelle (§11 historiques importants) — active seulement si per_page fourni ;
        // sinon liste complète (rétrocompatibilité : les assertions existantes lisent ->json('data')).
        $perPage = (int) $request->query('per_page', 0);
        if ($perPage > 0) {
            $perPage = max(1, min($perPage, 200));
            $page = max(1, (int) $request->query('page', 1));
            $total = (clone $query)->count();
            $items = $query->forPage($page, $perPage)->get();

            return response()->json([
                'data' => $items,
                'meta' => [
                    'total' => $total,
                    'per_page' => $perPage,
                    'current_page' => $page,
                    'last_page' => (int) max(1, (int) ceil($total / $perPage)),
                ],
            ]);
        }

        return response()->json(['data' => $query->get()]);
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
            'notes'         => ['nullable', 'string', 'max:5000'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'status'        => ['nullable', 'in:validee,a_valider'],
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
     * Modifier une transaction (montant, date, libellé, catégorie, compte, type, notes...) :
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
            'payment_method' => ['nullable', 'string', 'max:30'],
            'status'        => ['nullable', 'in:validee,a_valider'],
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

    /** Indicateurs financiers sur la période filtrée (§9) — évoluent selon les mêmes filtres que index(). */
    public function stats(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $rows = $this->applyFilters(Transaction::query(), $request, $household)->get(['type', 'amount', 'category']);

        $income = '0';
        $expense = '0';
        $uncategorized = 0;
        $byCategory = [];
        foreach ($rows as $row) {
            $cat = trim((string) ($row->category ?? ''));
            if ($cat === '') {
                $uncategorized++; // transactions non catégorisées (tous types) (§9)
            }
            if (in_array($row->type, ['revenu', 'remboursement'], true)) {
                // remboursement compté en revenus — convention alignée Dashboard/Reports (§10 cohérence).
                $income = bcadd($income, (string) $row->amount, 4);
            } elseif ($row->type === 'depense') {
                $expense = bcadd($expense, (string) $row->amount, 4);
                $key = $cat !== '' ? $cat : '(non catégorisé)';
                $byCategory[$key] = bcadd($byCategory[$key] ?? '0', (string) $row->amount, 4);
            }
            // virement EXCLU des revenus/dépenses (neutre pour le résultat — §10, aucune double comptabilisation).
        }

        arsort($byCategory);
        $top = [];
        foreach (array_slice($byCategory, 0, 20, true) as $name => $total) {
            $top[] = ['category' => (string) $name, 'total' => (string) $total];
        }

        return response()->json(['data' => [
            'total' => count($rows),
            'income' => $income,
            'expense' => $expense,
            'net' => bcsub($income, $expense, 4),
            'uncategorized_count' => $uncategorized,
            'expenses_by_category' => $top,
        ]]);
    }

    /** Filtres + recherche partagés entre index() et stats() — source de vérité unique (§5). */
    private function applyFilters(\Illuminate\Database\Eloquent\Builder $query, Request $request, \App\Modules\Workspaces\Models\Household $household): \Illuminate\Database\Eloquent\Builder
    {
        $query->where('household_id', $household->id);

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->query('project_id'));
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('description', 'ILIKE', '%'.$search.'%')
                    ->orWhere('category', 'ILIKE', '%'.$search.'%');
            });
        }

        if ($request->filled('from')) {
            $query->where('entry_date', '>=', substr((string) $request->query('from'), 0, 10));
        }
        if ($request->filled('to')) {
            $query->where('entry_date', '<=', substr((string) $request->query('to'), 0, 10));
        }
        if ($request->filled('month') && $request->filled('year')) {
            $m = str_pad((string) $request->query('month'), 2, '0', STR_PAD_LEFT);
            $query->whereRaw("TO_CHAR(entry_date, 'YYYY-MM') = ? ", [$request->query('year').'-'.$m]);
        }

        if ($request->filled('account_id')) {
            $query->where(function ($q) use ($request): void {
                $q->where('account_id', $request->query('account_id'))
                    ->orWhere('account_id_to', $request->query('account_id'));
            });
        }
        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->filled('type') && in_array($request->query('type'), Transaction::TYPES, true)) {
            $query->where('type', $request->query('type'));
        }
        if ($request->filled('source')) { // origine : manual | csv_import | pdf_import (§1)
            $query->where('source', $request->query('source'));
        }
        if ($request->filled('status') && in_array($request->query('status'), ['validee', 'a_valider'], true)) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('amount_min') && is_numeric($request->query('amount_min'))) {
            $query->where('amount', '>=', (float) $request->query('amount_min'));
        }
        if ($request->filled('amount_max') && is_numeric($request->query('amount_max'))) {
            $query->where('amount', '<=', (float) $request->query('amount_max'));
        }

        return $query;
    }
}