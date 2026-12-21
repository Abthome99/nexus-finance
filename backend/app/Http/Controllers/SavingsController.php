<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Household;
use App\Models\SavingsContribution;
use App\Models\SavingsGoal;
use App\Services\SavingsService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SavingsController extends Controller
{
    public function __construct(private SavingsService $savings)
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

    /** Synthèse : objectifs détaillés + totaux (page Épargne). */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);
        return response()->json($this->savings->summaryForHousehold((string) $household->id));
    }

    /** Derniers versements (avec nom d'objectif) pour la page Épargne. */
    public function recent(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $limit = max(1, min(50, (int) ($request->input('limit', 20))));

        $rows = \Illuminate\Support\Facades\DB::table('savings_contributions')
            ->join('savings_goals', 'savings_goals.id', '=', 'savings_contributions.goal_id')
            ->where('savings_contributions.household_id', $household->id)
            ->orderByDesc('savings_contributions.date')
            ->orderByDesc('savings_contributions.id')
            ->limit($limit)
            ->get([
                'savings_contributions.id',
                'savings_contributions.goal_id',
                'savings_goals.name as goal_name',
                'savings_contributions.date',
                'savings_contributions.amount',
                'savings_contributions.description',
                'savings_contributions.source_type',
            ]);
        return response()->json(['contributions' => $rows]);
    }

    /** KPI léger pour le tableau de bord. */
    public function dashboardSummary(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $s = $this->savings->summaryForHousehold((string) $household->id);
        return response()->json([
            'this_month_total' => $s['this_month_total'],
            'last_month_total' => $s['last_month_total'],
            'total_saved' => $s['total_saved'],
            'goals_count' => $s['goals_count'],
            'goals_open' => $s['goals_open'],
        ]);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'target_amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'deadline' => ['nullable', 'date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'status' => ['nullable', 'in:' . implode(',', SavingsGoal::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'account_id' => ['nullable', 'uuid'],
        ], [
            'name.required' => 'Le nom de l’objectif est obligatoire.',
            'target_amount.min' => 'Le montant cible doit être supérieur à 0.',
            'status.in' => 'Statut invalide (open, paused, completed ou cancelled).',
        ]);

        if (SavingsGoal::where('household_id', $household->id)->where('name', trim((string) $data['name']))->exists()) {
            return response()->json(['message' => 'Un objectif porte déjà ce nom dans ce foyer.'], 409);
        }

        if (! empty($data['account_id'])) {
            abort_unless(
                Account::where('id', $data['account_id'])->where('household_id', $household->id)->exists(),
                403,
                'Le compte référencé n’appartient pas à ce foyer.'
            );
        }

        $goal = SavingsGoal::create($data + [
            'household_id' => $household->id,
            'currency' => strtoupper((string) ($data['currency'] ?? 'EUR')) ?: 'EUR',
            'status' => $data['status'] ?? 'open',
        ]);

        return response()->json($goal, 201);
    }

    public function update(Request $request, SavingsGoal $goal)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $goal->household_id === (string) $household->id, 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'target_amount' => ['sometimes', 'numeric', 'min:0.01', 'max:999999999'],
            'deadline' => ['nullable', 'date'],
            'currency' => ['nullable', 'string', 'size:3'],
            'status' => ['sometimes', 'in:' . implode(',', SavingsGoal::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $goal->update($data);
        return response()->json($goal->fresh());
    }

    /** Suppression : les contributions sont supprimées en cascade par la base. */
    public function destroy(Request $request, SavingsGoal $goal)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $goal->household_id === (string) $household->id, 403);

        $name = $goal->name;
        $goal->delete();
        return response()->json(['deleted' => true, 'message' => '« ' . $name . ' » supprimé avec ses versements.']);
    }

    /** Ajout d’un versement ; clôture automatique si l’objectif est atteint (et réouverture symétrique). */
    public function addContribution(Request $request, SavingsGoal $goal)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $goal->household_id === (string) $household->id, 403);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:250'],
            'source_type' => ['nullable', 'in:manual,automatic,transfer'],
            'transaction_id' => ['nullable', 'integer'],
        ], [
            'amount.min' => 'Le versement doit être supérieur à 0.',
        ]);

        try {
            $contribution = SavingsContribution::create($data + [
                'household_id' => $household->id,
                'goal_id' => $goal->id,
                'date' => $data['date'] ?? now()->toDateString(),
                'source_type' => $data['source_type'] ?? 'manual',
                'created_by' => Auth::id(),
            ]);
        } catch (QueryException $e) {
            // Contrainte UNIQUE sur transaction_id : rattachement déjà existant.
            if ((int) ($e->getCode() ?: 0) === 23505 || str_contains($e->getMessage(), 'duplicate key')) {
                return response()->json([
                    'message' => 'Cette transaction bancaire est déjà rattachée à un versement — pas de double comptabilisation.',
                ], 409);
            }
            throw $e;
        }

        // Statut synchronisé après chaque versement (honnêteté des totaux).
        $saved = SavingsContribution::where('goal_id', $goal->id)->sum('amount');
        $target = (float) $goal->target_amount;
        $completedNow = false;
        if ($goal->status === 'open' && bccomp((string) $saved, (string) $target, 4) >= 0) {
            $goal->update(['status' => 'completed']);
            $completedNow = true;
        }

        return response()->json([
            'contribution' => $contribution,
            'total_saved' => number_format((float) $saved, 2, '.', ''),
            'goal_completed' => $completedNow,
        ], 201);
    }

    public function deleteContribution(Request $request, SavingsContribution $contribution)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $contribution->household_id === (string) $household->id, 403);

        $goalId = $contribution->goal_id;
        $contribution->delete();

        // Re-synchronise le statut si l'objectif repasse sous la cible.
        $goal = SavingsGoal::find($goalId);
        if ($goal && in_array($goal->status, ['open', 'completed'], true)) {
            $saved = (float) SavingsContribution::where('goal_id', $goalId)->sum('amount');
            if ($goal->status === 'completed' && bccomp((string) $saved, (string) $goal->target_amount, 4) < 0) {
                $goal->update(['status' => 'open']);
            }
        }

        return response()->json(['deleted' => true]);
    }
}
