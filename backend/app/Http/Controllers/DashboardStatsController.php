<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardStatsController extends Controller
{
    private function resolveHousehold(Request $request): string
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403,
            'Accès refusé à ce foyer.'
        );
        return (string) $hid;
    }

    /**
     * Série mensuelle revenus/dépenses calculée EN SQL côté serveur —
     * sans aucune limite de lignes (le client ne dépend plus d'un per_page).
     *
     * Règles comptables appliquées à l'identique partout :
     *  - seules les transactions publiées (status = posted) comptent ;
     *  - revenus = income + refund, dépenses = expense, virements exclus du net
     *    (neutres entre comptes, jamais comptés deux fois) ;
     *  - aucune distinction d'origine : saisie manuelle et import bancaire
     *    sont traitées exactement pareil.
     *
     * Retourne aussi le « solde orphelin » : operations publiées sans compte
     * rattaché (excluant virements), afin que le dashboard combine soldes des
     * comptes + ce segment pour un solde total honnête.
     */
    public function monthly(Request $request)
    {
        $hid = $this->resolveHousehold($request);

        $months = max(1, min(36, (int) $request->input('months', 13)));

        // Agrégats par mois calendaire, calculés directement en PostgreSQL.
        $rows = DB::table('transactions')
            ->where('household_id', $hid)
            ->where('status', 'posted')
            ->selectRaw(
                "TO_CHAR(date, 'YYYY-MM') AS mois, "
                . "COALESCE(SUM(CASE WHEN type IN ('income','refund') THEN amount ELSE 0 END), 0) AS revenus, "
                . "COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS depenses, "
                . "COUNT(*) AS nb"
            )
            ->groupByRaw("TO_CHAR(date, 'YYYY-MM')")
            ->get()
            ->keyBy('mois');

        // Série complète des N derniers mois glissants — y compris les mois vides
        // (un mois sans transaction vaut 0, il n'est pas absent).
        $series = [];
        $cursor = now()->startOfMonth();
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = $cursor->copy()->subMonths($i)->format('Y-m');
            $row = $rows->get($ym);
            $income  = round((float) ($row->revenus ?? 0), 2);
            $expense = round((float) ($row->depenses ?? 0), 2);
            $series[] = [
                'mois' => $ym,
                'revenus' => $income,
                'depenses' => $expense,
                'net' => round($income - $expense, 2),
                'nombre_operations' => (int) ($row->nb ?? 0),
            ];
        }

        // Solde orphelin (même définition que le calcul client historique).
        $orphan = DB::table('transactions')
            ->where('household_id', $hid)
            ->where('status', 'posted')
            ->whereNull('account_id_from')
            ->whereNull('account_id_to')
            ->whereNotIn('type', ['transfer'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type IN ('income','refund') THEN amount ELSE -amount END), 0) AS net")
            ->first();

        return response()->json([
            'mois' => $series,
            'orphan_net' => round((float) ($orphan->net ?? 0), 2),
            'courant_mois' => $cursor->format('Y-m'),
        ]);
    }
}