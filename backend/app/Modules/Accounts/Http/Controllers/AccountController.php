<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountController
{
    public function __construct(private readonly HouseholdResolver $resolver) {}

    /** Liste des comptes du foyer avec solde calculé (initial + mouvements via lignes comptables). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $accounts = Account::query()
            ->where('household_id', $household->id)
            ->orderBy('name')
            ->get();

        // Soldes via journal_lines (débits augmentent les comptes d'actif, crédits les diminuent).
        $movementSums = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $household->id)
            ->groupBy('journal_lines.account_code')
            ->select('journal_lines.account_code', DB::raw('COALESCE(SUM(journal_lines.debit),0) AS total_debit'), DB::raw('COALESCE(SUM(journal_lines.credit),0) AS total_credit'))
            ->get()
            ->keyBy('account_code');

        $data = $accounts->map(function (Account $account) use ($movementSums) {
            $sums = $movementSums->get($account->account_code);
            $net = $sums
                ? bcsub((string) $sums->total_debit, (string) $sums->total_credit, 4)
                : '0.0000';

            return [
                'id'              => $account->id,
                'name'            => $account->name,
                'type'            => $account->type,
                'currency'        => $account->currency,
                'initial_balance' => (string) $account->initial_balance,
                'balance'         => bcadd((string) $account->initial_balance, $net, 4),
                'movements'       => $net,
            ];
        });

        return response()->json(['data' => $data]);
    }

    /** Créer un compte (solde initial décimal). */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'type'            => ['required', 'in:'.implode(',', Account::TYPES)],
            'currency'        => ['required', 'string', 'size:3'],
            'initial_balance' => ['nullable', 'numeric'],
        ]);

        $account = Account::create([
            'household_id'    => $household->id,
            'name'            => $validated['name'],
            'type'            => $validated['type'],
            'currency'        => strtoupper($validated['currency']),
            'initial_balance' => $validated['initial_balance'] ?? 0,
        ]);

        return response()->json(['data' => $account], 201);
    }

    /**
     * Modifier un compte (nom, type, devise, solde initial). Le solde initial ne réécrit
     * JAMAIS l'historique comptable : les mouvements restent intacts (règle 6 — pas de
     * double comptabilisation), seul le point de départ est corrigé si besoin.
     */
    public function update(Request $request, string $account): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        // Identifiant malformé → 422 avant toute requête SQL (colonne uuid : PostgreSQL
        // sinon planche en 500 sur SQLSTATE 22P02).
        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $account], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de compte invalide.'], 422);
        }

        $existing = Account::query()
            ->where('household_id', $household->id)
            ->where('id', $account)
            ->firstOrFail(); // 404 si absent ou hors foyer (isolation — règle 3).

        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'type'            => ['required', 'in:'.implode(',', Account::TYPES)],
            'currency'        => ['required', 'string', 'size:3'],
            'initial_balance' => ['nullable', 'numeric'],
        ]);

        $existing->update([
            'name'            => $validated['name'],
            'type'            => $validated['type'],
            'currency'        => strtoupper($validated['currency']),
            'initial_balance' => $validated['initial_balance'] ?? $existing->initial_balance,
        ]);

        return response()->json(['data' => $existing]);
    }

    /**
     * Supprimer un compte — AVEC GARDE : la FK transactions.account_id est en cascade,
     * donc supprimer un compte utilisé effacerait tout son historique bancaire. Refus
     * explicite (422) tant que des transactions y sont rattachées ; le compte déjà
     * supprimé ou hors foyer renvoie 404 (isolation — règle 3).
     */
    public function destroy(Request $request, string $account): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $idCheck = \Illuminate\Support\Facades\Validator::make(['id' => $account], ['id' => ['uuid']]);
        if ($idCheck->fails()) {
            return response()->json(['message' => 'Identifiant de compte invalide.'], 422);
        }

        $existing = Account::query()
            ->where('household_id', $household->id)
            ->where('id', $account)
            ->firstOrFail();

        // Garde anti-suppression destructive : historique bancaire rattaché.
        $nbTransactions = \App\Modules\Transactions\Models\Transaction::query()
            ->where('household_id', $household->id)
            ->where(function ($q) use ($account): void {
                $q->where('account_id', $account)->orWhere('account_id_to', $account);
            })
            ->count();

        if ($nbTransactions > 0) {
            return response()->json([
                'message' => 'Ce compte a '.($nbTransactions > 1 ? "$nbTransactions transactions" : 'une transaction').' rattachée(s) : suppression refusée pour préserver l’historique bancaire. Supprimez ou rattachez d’abord ces opérations, ou modifiez le compte (nom/type/devise) au lieu de le supprimer.',
            ], 422);
        }

        $existing->delete();

        return response()->json(['message' => 'Compte supprimé.'], 200);
    }
}