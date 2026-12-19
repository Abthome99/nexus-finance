<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Household;
use App\Models\JournalLine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountController extends Controller
{
    /**
     * Résolution sécurisée du foyer : l'utilisateur doit être membre.
     */
    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    /** Liste des comptes avec solde calculé (initial + débits − crédits). */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $sums = JournalLine::selectRaw('account_id, SUM(debit) AS d, SUM(credit) AS c')
            ->whereIn('account_id', $household->accounts()->pluck('id'))
            ->groupBy('account_id')->get()->keyBy('account_id');

        $accounts = $household->accounts()->get()
            ->map(function (Account $a) use ($sums) {
                $s = $sums->get($a->id);
                $a->balance = round((float) $a->initial_balance + ((float) ($s->d ?? 0)) - ((float) ($s->c ?? 0)), 2);
                return $a;
            });

        return response()->json($accounts);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'type' => 'required|in:cash,bank,savings,investment,loan_account',
            'currency' => 'sometimes|string|size:3',
            'initial_balance' => 'nullable|numeric|between:-9999999999,9999999999',
            'is_common' => 'boolean',
        ]);

        $account = $household->accounts()->create($data + ['currency' => $data['currency'] ?? 'EUR']);

        return response()->json($account, 201);
    }

    public function update(Request $request, Account $account)
    {
        abort_unless($account->household_id === Auth::user()->memberships()->where('household_id', $account->household_id)->value('household_id'), 403);

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'type' => 'sometimes|in:cash,bank,savings,investment,loan_account',
            // Le solde affiché = initial + mouvements : modifier le solde initial
            // ajuste donc le solde courant sans jamais falsifier le grand livre.
            'initial_balance' => ['sometimes', 'numeric', 'between:-9999999999,9999999999'],
            'is_common' => 'boolean',
        ]);

        $account->update($data);

        return response()->json($account);
    }

    /**
     * Suppression d'un compte même avec des mouvements :
     * tout se fait dans UNE transaction DB et le frontend exige une confirmation
     * explicite détaillée (règle n°17 — opération financière sensible).
     * Nettoyage ordonné : lignes du grand livre rattachées, références dans les
     * transactions, puis le compte lui-même.
     */
    public function destroy(Request $request, Account $account)
    {
        abort_unless($account->household_id === Auth::user()->memberships()->where('household_id', $account->household_id)->value('household_id'), 403);

        \Illuminate\Support\Facades\DB::transaction(function () use ($account) {
            // 1. Lignes du grand livre qui référencent ce compte.
            JournalLine::where('account_id', $account->id)->delete();
            // 2. Références du compte dans les transactions (mises à NULL, jamais inventées).
            \Illuminate\Support\Facades\DB::table('transactions')
                ->where('household_id', $account->household_id)
                ->whereIn('account_id_from', [$account->id])
                ->update(['account_id_from' => null]);
            \Illuminate\Support\Facades\DB::table('transactions')
                ->where('household_id', $account->household_id)
                ->whereIn('account_id_to', [$account->id])
                ->update(['account_id_to' => null]);
            // 3. Enfin le compte.
            $account->delete();
        });

        return response()->noContent();
    }
}
