<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Services\ReconciliationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReconciliationController extends Controller
{
    public function __construct(private ReconciliationService $recon)
    {
    }

    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403,
            'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    /** Exécute le rapprochement (certaines appliquées, probables en attente). */
    public function run(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $validated = $request->validate([
            'tolerance_pct' => ['nullable', 'numeric', 'min:0', 'max:20'],
        ]);
        $result = $this->recon->run(
            (string) $household->id,
            isset($validated['tolerance_pct']) ? (float) $validated['tolerance_pct'] : ReconciliationService::DEFAULT_TOLERANCE_PCT
        );
        return response()->json(array_merge([
            'message' => 'Rapprochement terminé.',
            'parameters' => [
                'tolerance_pct' => isset($validated['tolerance_pct']) ? (float) $validated['tolerance_pct'] : ReconciliationService::DEFAULT_TOLERANCE_PCT,
                'fenetres_jours' => [ReconciliationService::DATE_WINDOW_BEFORE_DAYS, ReconciliationService::DATE_WINDOW_AFTER_DAYS],
            ],
        ], $result));
    }

    /** Correspondances probables en attente de confirmation utilisateur — enrichies (noms, montants, dates). */
    public function pending(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $rows = \Illuminate\Support\Facades\DB::table('reconciliation_logs')
            ->join('subscriptions', 'subscriptions.id', '=', 'reconciliation_logs.subscription_id')
            ->join('recurring_occurrences', 'recurring_occurrences.id', '=', 'reconciliation_logs.occurrence_id')
            ->join('transactions', 'transactions.id', '=', 'reconciliation_logs.transaction_id')
            ->where('reconciliation_logs.household_id', $household->id)
            ->where('reconciliation_logs.status', 'pending')
            ->orderByDesc('reconciliation_logs.score')
            ->limit(50)
            ->get([
                'reconciliation_logs.id as log_id',
                'reconciliation_logs.score',
                'reconciliation_logs.level',
                'reconciliation_logs.amount_diff',
                'subscriptions.name as subscription_name',
                'subscriptions.frequency',
                'recurring_occurrences.due_date as occurrence_due_date',
                'recurring_occurrences.amount as occurrence_amount',
                'transactions.date as transaction_date',
                'transactions.description as transaction_description',
                'transactions.amount as transaction_amount',
            ]);
        return response()->json(['pending' => $rows]);
    }

    /** Journal complet des rapprochements (certaines auto, confirmations, rejets). */
    public function history(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $rows = \Illuminate\Support\Facades\DB::table('reconciliation_logs')
            ->join('subscriptions', 'subscriptions.id', '=', 'reconciliation_logs.subscription_id')
            ->leftJoin('recurring_occurrences', 'recurring_occurrences.id', '=', 'reconciliation_logs.occurrence_id')
            ->leftJoin('transactions', 'transactions.id', '=', 'reconciliation_logs.transaction_id')
            ->where('reconciliation_logs.household_id', $household->id)
            ->orderByDesc('reconciliation_logs.id')
            ->limit(100)
            ->get([
                'reconciliation_logs.id as log_id',
                'reconciliation_logs.status',
                'reconciliation_logs.level',
                'reconciliation_logs.score',
                'reconciliation_logs.amount_diff',
                'subscriptions.name as subscription_name',
                'recurring_occurrences.due_date as occurrence_due_date',
                'transactions.date as transaction_date',
                'transactions.description as transaction_description',
                'transactions.amount as transaction_amount',
                'reconciliation_logs.created_at',
            ]);
        return response()->json(['history' => $rows]);
    }

    public function confirm(Request $request, int $log)
    {
        $household = $this->resolveHousehold($request);
        $ok = $this->recon->confirm($log, (string) $household->id);
        return response()->json(['confirmed' => $ok], $ok ? 200 : 409);
    }

    public function reject(Request $request, int $log)
    {
        $household = $this->resolveHousehold($request);
        $ok = $this->recon->reject($log, (string) $household->id);
        return response()->json(['rejected' => $ok]);
    }
}
