<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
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

    /** Vue générale + liste des projets avec dépenses réelles et avancement tâches. */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);

        // Dépenses rattachées par projet en une passe (somme brute, type dépense).
        $spent = DB::table('transactions')
            ->where('household_id', $household->id)
            ->whereNotNull('project_id')
            ->selectRaw('project_id, SUM(amount) AS total, COUNT(*) AS nb')
            ->groupBy('project_id')->get()->keyBy('project_id');

        $tasks = DB::table('project_tasks')
            ->where('household_id', $household->id)
            ->selectRaw('project_id, COUNT(*) AS total, SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) AS done')
            ->groupBy('project_id')->get()->keyBy('project_id');

        // Tri métier compatible PostgreSQL (FIELD() n'existe qu'en MySQL).
        $projects = Project::where('household_id', $household->id)
            ->orderByRaw("CASE status WHEN 'in_progress' THEN 0 WHEN 'planned' THEN 1 WHEN 'done' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get()
            ->map(function (Project $p) use ($spent, $tasks) {
                $sp = $spent->get($p->id);
                $tk = $tasks->get($p->id);
                $done = (int) ($tk->done ?? 0); $totalTasks = (int) ($tk->total ?? 0);
                $budget = $p->budget_total !== null ? (float) $p->budget_total : null;
                $sVal = round((float) ($sp->total ?? 0), 2);

                return [
                    'id' => (string) $p->id,
                    'name' => $p->name,
                    'notes' => $p->notes,
                    'type' => $p->type,
                    'status' => $p->status,
                    'priority' => $p->priority,
                    'start_date' => $p->start_date?->toDateString(),
                    'end_date' => $p->end_date?->toDateString(),
                    'overdue' => $p->end_date && $p->end_date->lt(now()->startOfDay()) && ! in_array($p->status, ['done', 'cancelled', 'archived'], true),
                    'budget_total' => $budget !== null ? number_format($budget, 2, '.', '') : null,
                    'spent' => number_format($sVal, 2, '.', ''),
                    'pct_budget' => ($budget && $budget > 0) ? round(min(150.0, $sVal / $budget * 100), 1) : null,
                    'remaining' => ($budget !== null) ? number_format(max(0.0, $budget - $sVal), 2, '.', '') : null,
                    'color' => $p->color,
                    'tasks_done' => $done,
                    'tasks_total' => $totalTasks,
                    'tasks_pct' => $totalTasks > 0 ? round($done / $totalTasks * 100, 1) : 0.0,
                ];
            });

        $counts = $projects->countBy('status');
        return response()->json([
            'stats' => [
                'in_progress' => $counts['in_progress'] ?? 0,
                'planned' => $counts['planned'] ?? 0,
                'done' => $counts['done'] ?? 0,
                'overdue' => $projects->where('overdue', true)->count(),
                'budget_total' => number_format((float) $projects->sum(fn ($p) => (float) ($p['budget_total'] ?? 0)), 2, '.', ''),
                'spent_total' => number_format((float) $projects->sum(fn ($p) => (float) $p['spent']), 2, '.', ''),
            ],
            'projects' => $projects->all(),
        ]);
    }

    private function projectRules(bool $create): array
    {
        $base = $create ? ['required'] : ['sometimes', 'required'];
        return [
            'name' => [...$base, 'string', 'max:120'],
            'type' => ['nullable', 'in:' . implode(',', Project::TYPES)],
            'status' => ['nullable', 'in:' . implode(',', Project::STATUSES)],
            'priority' => ['nullable', 'in:' . implode(',', Project::PRIORITIES)],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'budget_total' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $data = $request->validate($this->projectRules(true), [
            'name.required' => 'Le nom du projet est obligatoire.',
            'status.in' => 'Statut invalide.',
            'color.regex' => 'Couleur invalide (format #RRGGBB).',
        ]);

        $project = Project::create($data + [
            'household_id' => $household->id,
            'type' => $data['type'] ?? 'personal',
            'status' => $data['status'] ?? 'planned',
            'priority' => $data['priority'] ?? 'normal',
        ]);
        return response()->json($project, 201);
    }

    public function update(Request $request, Project $project)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $project->household_id === (string) $household->id, 403);

        $data = $request->validate($this->projectRules(false), [
            'color.regex' => 'Couleur invalide (format #RRGGBB).',
        ]);
        $project->update($data);
        return response()->json($project->fresh());
    }

    public function destroy(Request $request, Project $project)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $project->household_id === (string) $household->id, 403);
        $name = $project->name;
        $project->delete(); // tâches en cascade ; transactions dé-liées par la FK SET NULL
        return response()->json(['deleted' => true, 'message' => '« ' . $name . ' » supprimé (tâches incluses).']);
    }

    /* ---------- Tâches / jalons ---------- */

    public function tasksList(Request $request, Project $project)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $project->household_id === (string) $household->id, 403);
        return response()->json(['tasks' => ProjectTask::where('project_id', $project->id)->orderBy('sort_order')->get()]);
    }

    public function taskStore(Request $request, Project $project)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $project->household_id === (string) $household->id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'due_date' => ['nullable', 'date'],
            'priority' => ['nullable', 'in:' . implode(',', Project::PRIORITIES)],
            'is_milestone' => ['nullable', 'boolean'],
            'parent_task_id' => ['nullable', 'uuid'],
        ], [
            'title.required' => 'Le libellé de la tâche est obligatoire.',
        ]);

        if (! empty($data['parent_task_id'])) {
            abort_unless(
                ProjectTask::where('id', $data['parent_task_id'])
                    ->where('project_id', $project->id)->exists(),
                403, 'La tâche parente n’appartient pas à ce projet.'
            );
        }

        $task = ProjectTask::create($data + [
            'household_id' => $household->id,
            'project_id' => $project->id,
            'sort_order' => (int) ProjectTask::where('project_id', $project->id)->max('sort_order') + 1,
        ]);
        return response()->json($task, 201);
    }

    public function taskUpdate(Request $request, ProjectTask $task)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $task->household_id === (string) $household->id, 403);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'due_date' => ['nullable', 'date'],
            'priority' => ['sometimes', 'in:' . implode(',', Project::PRIORITIES)],
            'completed' => ['nullable', 'boolean'],
        ]);

        if (array_key_exists('completed', $data) && $data['completed'] !== null) {
            $task->completed_at = $data['completed'] ? now() : null;
        }
        unset($data['completed']);
        if ($data !== []) { $task->fill($data); }
        $task->save();
        return response()->json($task->fresh());
    }

    public function taskDestroy(Request $request, ProjectTask $task)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $task->household_id === (string) $household->id, 403);
        $task->delete();
        return response()->json(['deleted' => true]);
    }

    /* ---------- Dépenses rattachées ---------- */

    public function expenses(Request $request, Project $project)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $project->household_id === (string) $household->id, 403);

        $rows = Transaction::where('household_id', $household->id)->where('project_id', $project->id)
            ->orderByDesc('date')->get(['id', 'date', 'type', 'amount', 'description']);
        $total = round((float) $rows->sum(fn ($t) => (float) $t->amount), 2);

        return response()->json(['expenses' => $rows, 'total' => number_format($total, 2, '.', ''), 'count' => count($rows)]);
    }

    public function attachExpense(Request $request, Project $project)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $project->household_id === (string) $household->id, 403);
        $data = $request->validate(['transaction_id' => ['required', 'integer']]);

        $tx = Transaction::where('household_id', $household->id)->find($data['transaction_id']);
        abort_unless($tx !== null, 404, 'Transaction introuvable dans ce foyer.');
        if ($tx->project_id !== null) {
            return response()->json(['message' => 'Cette transaction est déjà rattachée à un autre projet.'], 409);
        }
        $tx->update(['project_id' => $project->id]);
        return response()->json(['attached' => true, 'transaction' => $tx->fresh(['id', 'date', 'type', 'amount', 'description'])]);
    }

    public function detachExpense(Request $request, Project $project)
    {
        $household = $this->resolveHousehold($request);
        abort_unless((string) $project->household_id === (string) $household->id, 403);
        $data = $request->validate(['transaction_id' => ['required', 'integer']]);

        $updated = Transaction::where('household_id', $household->id)
            ->where('project_id', $project->id)->where('id', $data['transaction_id'])
            ->update(['project_id' => null]);
        return response()->json(['detached' => $updated > 0]);
    }
}