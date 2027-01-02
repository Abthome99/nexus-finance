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
}