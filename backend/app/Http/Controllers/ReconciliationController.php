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
                'tolerance_euros_max' => 0.5,
                'fenetres_jours' => [ReconciliationService::DATE_WINDOW_BEFORE_DAYS, ReconciliationService::DATE_WINDOW_AFTER_DAYS],
            ],
        ], $result));
    }

    /** Correspondances probables en attente de confirmation utilisateur. */
    public function pending(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $rows = \Illuminate\Support\Facades\DB::table('reconciliation_logs')
            ->where('household_id', $household->id)
            ->where('status', 'pending')
            ->orderByDesc('score')
            ->limit(50)
            ->get();
        return response()->json(['pending' => $rows]);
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
