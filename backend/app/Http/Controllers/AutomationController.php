<?php

namespace App\Http\Controllers;

use App\Models\AutomationRule;
use App\Models\Household;
use App\Services\AutomationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AutomationController extends Controller
{
    public function __construct(private AutomationService $automation)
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

    /** Règles + derniers exécutions (journal). */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $rules = AutomationRule::where('household_id', $household->id)->orderByDesc('updated_at')->get();
        $runs = \Illuminate\Support\Facades\DB::table('automation_runs')
            ->join('automation_rules', 'automation_rules.id', '=', 'automation_runs.rule_id')
            ->where('automation_runs.household_id', $household->id)
            ->orderByDesc('automation_runs.id')->limit(20)
            ->get([
                'automation_runs.id as run_id', 'automation_runs.status', 'automation_runs.context',
                'automation_runs.run_at', 'automation_rules.name as rule_name',
            ]);
        return response()->json(['rules' => $rules, 'recent_runs' => $runs]);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $data = $this->validateRule($request);
        $rule = AutomationRule::create($data + [
            'household_id' => $household->id,
            // Colonne héritée NOT NULL : v1 utilise la notification par défaut du service.
            'actions' => [],
            'is_active' => $data['is_active'] ?? true,
            'cooldown_minutes' => $data['cooldown_minutes'] ?? 60,
        ]);
        return response()->json($rule, 201);
    }

    public function update(Request $request, AutomationRule $rule)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $rule->household_id === (string) $household->id, 403);
        $data = $this->validateRule($request, false);
        $rule->update($data);
        return response()->json($rule->fresh());
    }

    public function toggle(Request $request, AutomationRule $rule)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $rule->household_id === (string) $household->id, 403);
        $rule->update(['is_active' => !$rule->is_active]);
        return response()->json(['is_active' => (bool) $rule->fresh()->is_active]);
    }

    public function destroy(Request $request, AutomationRule $rule)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $rule->household_id === (string) $household->id, 403);
        $name = $rule->name;
        $rule->delete();
        return response()->json(['deleted' => true, 'message' => 'Règle « ' . $name . ' » supprimée.']);
    }

    /** Test immédiat sur tout le foyer (bouton UI + utile en dépannage). */
    public function runNow(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $result = $this->automation->runForHousehold((string) $household->id);
        return response()->json([
            'message' => 'Évaluation terminée : ' . $result['fired'] . ' déclenchée(s), '
                . $result['skipped'] . ' ignorée(s), ' . $result['failed'] . ' en échec.',
        ] + $result);
    }

    /* ---------- Notifications générées par les règles ---------- */

    public function notifications(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $rows = \Illuminate\Support\Facades\DB::table('notifications')
            ->where('household_id', $household->id)
            ->orderByRaw('read_at IS NOT NULL ASC')
            ->orderByDesc('created_at')->limit(20)->get();
        return response()->json(['notifications' => $rows]);
    }

    public function markRead(Request $request, int $id)
    {
        $household = $this->resolveHousehold($request);
        $updated = \Illuminate\Support\Facades\DB::table('notifications')
            ->where('household_id', $household->id)->where('id', $id)
            ->update(['read_at' => now()]);
        return response()->json(['marked' => $updated > 0]);
    }

    private function validateRule(Request $request, bool $create = true): array
    {
        return $request->validate([
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:120'],
            'trigger.type' => [$create ? 'required' : 'sometimes', 'in:' . implode(',', AutomationRule::TRIGGERS)],
            'trigger.params' => ['nullable', 'array'],
            'cooldown_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Le nom de la règle est obligatoire.',
            'trigger.type.in' => 'Type de déclencheur inconnu (balance_below, balance_above, budget_percent_exceeded ou due_date_within_days).',
        ]);
    }
}