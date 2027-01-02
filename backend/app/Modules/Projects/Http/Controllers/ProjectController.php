<?php

namespace App\Modules\Projects\Http\Controllers;

use App\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectActivity;
use App\Modules\Projects\Models\ProjectTask;
use App\Modules\Projects\Services\ProjectService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ProjectController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ProjectService $service,
    ) {}

    /** Liste des projets du foyer — filtres statut/kind/recherche ; archivés exclus par défaut. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'status'           => ['nullable', 'in:' . implode(',', Project::STATUSES)],
            'kind'             => ['nullable', 'in:' . implode(',', Project::KINDS)],
            'q'                => ['nullable', 'string', 'max:100'],
            'include_archived' => ['nullable', 'boolean'],
        ]);

        $query = Project::where('household_id', $household->id);

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        } elseif (empty($validated['include_archived'])) {
            $query->where('status', '!=', 'archive'); // archivés exclus par défaut (volet 2)
        }
        if (!empty($validated['kind'])) {
            $query->where('kind', $validated['kind']);
        }
        if (!empty($validated['q'])) {
            $search = trim((string) $validated['q']);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%")
                    ->orWhere('category', 'ilike', "%{$search}%");
            });
        }

        $projects = $query->orderByRaw("CASE WHEN status = 'en_cours' THEN 0 ELSE 1 END")->orderBy('created_at')->get();

        $data = $projects->map(function (Project $p) {
            return array_merge($this->present($p), [
                'progress' => $this->service->progress($p),
                'budget'   => $this->service->budgetView($p),
            ]);
        })->values();

        return response()->json(['data' => $data]);
    }

    /** Vue générale (volet 1) : compteurs statuts/kinds, projets actifs, budget prévisionnel agrégé. */
    public function overview(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        return response()->json(['data' => $this->service->overview($household)]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate($this->projectRules(forUpdate: false));

        try {
            $project = $this->service->create($household, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        ProjectActivity::log($household->id, $project->id, $user->id, 'projet.cree', 'project', $project->id, ['name' => $project->name]);

        return response()->json(['data' => $this->present($project)], 201);
    }

    /** Détail : projet + tâches (avec commentaires) + progression + budget réel vs prévisionnel. */
    public function show(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        return response()->json([
            'data'     => $this->present($projectModel),
            'tasks'    => $this->service->tasksWithComments($projectModel),
            'progress' => $this->service->progress($projectModel),
            'budget'   => $this->service->budgetView($projectModel),
        ]);
    }

    public function update(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $validated = $request->validate($this->projectRules(forUpdate: true));

        try {
            $updated = $this->service->update($projectModel, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        ProjectActivity::log($household->id, $updated->id, $user->id, 'projet.modifie', 'project', $updated->id);

        return response()->json(['data' => $this->present($updated)]);
    }

    /** Suppression : les transactions rattachées SURVIVENT (lien relâché, jamais de perte comptable). */
    public function destroy(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        ProjectActivity::log($household->id, $projectModel->id, $user->id, 'projet.supprime', 'project', $projectModel->id, ['name' => $projectModel->name]);
        $this->service->delete($projectModel);

        return response()->json(['message' => 'Projet supprimé (transactions conservées).']);
    }

    /** Duplication : métadonnées + tâches (remet à faire) ; jamais les transactions ni l'état réalisé. */
    public function duplicate(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        try {
            $copy = $this->service->duplicate($projectModel);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        ProjectActivity::log($household->id, $copy->id, $user->id, 'projet.duplique', 'project', $copy->id, ['source' => $projectModel->name, 'copie' => $copy->name]);

        return response()->json(['data' => $this->present($copy)], 201);
    }

    // ---- Tâches (volet 5) ----

    public function storeTask(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $validated = $request->validate($this->taskRules(forUpdate: false));
        $assignee = $this->resolveAssignee($request, $household, $validated['assignee_user_id'] ?? null);

        // La sous-tâche parent doit appartenir AUSSI à ce projet (pas de tâche orpheline inter-foyer).
        if (!empty($validated['parent_task_id'])) {
            $parentExists = ProjectTask::where('id', $validated['parent_task_id'])
                ->where('household_id', $household->id)
                ->where('project_id', $projectModel->id)
                ->exists();
            if (!$parentExists) {
                return response()->json(['message' => 'Tâche parente introuvable dans ce projet.'], 422);
            }
        }

        try {
            $task = $this->service->createTask($household, $projectModel, $validated, $assignee);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        ProjectActivity::log($household->id, $projectModel->id, $user->id, 'tache.creee', 'project_task', $task->id, ['title' => $task->title]);

        return response()->json(['data' => $this->presentTask($task)], 201);
    }

    public function updateTask(Request $request, string $project, string $task): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $taskModel = ProjectTask::where('id', $task)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();

        $validated = $request->validate($this->taskRules(forUpdate: true));
        $assignee = $this->resolveAssignee($request, $household, $validated['assignee_user_id'] ?? null);

        // Le responsable (même en modification) doit être membre du foyer — isolation (règle 3).
        if ($assignee !== null) {
            $isMember = \App\Modules\Workspaces\Models\HouseholdMember::query()
                ->where('household_id', $household->id)
                ->where('user_id', $assignee->id)
                ->exists();
            if (!$isMember) {
                return response()->json(['message' => 'Le responsable doit être membre du foyer.'], 422);
            }
        }

        // Ré-attribution de parent : jamais de cycle (soi-même), parent doit appartenir au même projet.
        if (!empty($validated['parent_task_id'])) {
            if ($validated['parent_task_id'] === $taskModel->id) {
                return response()->json(['message' => 'Une tâche ne peut pas être sa propre parente.'], 422);
            }
            $parentExists = ProjectTask::where('id', $validated['parent_task_id'])
                ->where('household_id', $household->id)
                ->where('project_id', $projectModel->id)
                ->exists();
            if (!$parentExists) {
                return response()->json(['message' => 'Tâche parente introuvable dans ce projet.'], 422);
            }
        }

        $payload = array_filter($validated, fn ($v) => $v !== null);
        if (array_key_exists('assignee_user_id', $validated)) {
            $payload['assignee_user_id'] = $assignee?->id; // null explicitement = retire le responsable
        }

        // Horodatage de complétion posé côté serveur uniquement (jamais accepté du client).
        if (($payload['status'] ?? null) === 'fait' && $taskModel->status !== 'fait') {
            $payload['completed_at'] = now();
        } elseif (array_key_exists('status', $validated) && $validated['status'] !== 'fait' && $taskModel->status === 'fait') {
            $payload['completed_at'] = null;
        }

        $taskModel->fill($payload)->save();

        ProjectActivity::log($household->id, $projectModel->id, $user->id, 'tache.modifiee', 'project_task', $taskModel->id);

        return response()->json(['data' => $this->presentTask($taskModel->fresh())]);
    }

    public function destroyTask(Request $request, string $project, string $task): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $taskModel = ProjectTask::where('id', $task)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();

        ProjectActivity::log($household->id, $projectModel->id, $user->id, 'tache.supprimee', 'project_task', $taskModel->id, ['title' => $taskModel->title]);
        $taskModel->delete(); // commentaires en cascade ; sous-tâches deviennent racines (nullOnDelete)

        return response()->json(['message' => 'Tâche supprimée.']);
    }

    /** Commentaire de tâche — auteur tracé (utilisateur authentifié), jamais supposable. */
    public function storeComment(Request $request, string $project, string $task): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $project)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $taskModel = ProjectTask::where('id', $task)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $taskModel->comments()->create([
            'project_task_id' => $taskModel->id,
            'user_id'         => $user->id,
            'body'            => $validated['body'],
        ]);

        ProjectActivity::log($household->id, $projectModel->id, $user->id, 'commentaire.ajoute', 'project_task_comment', $comment->id);

        return response()->json(['data' => [
            'id'         => $comment->id,
            'body'       => $comment->body,
            'author'     => $user->name,
            'created_at' => $comment->created_at?->toIso8601String(),
        ]], 201);
    }

    // ---- Helpers ----

    private function present(Project $p): array
    {
        return [
            'id'           => $p->id,
            'name'         => $p->name,
            'description'  => $p->description,
            'status'       => $p->status,
            'priority'     => $p->priority,
            'kind'         => $p->kind,
            'category'     => $p->category,
            'tags'         => $p->tags ?? [],
            'color'        => $p->color,
            'icon'         => $p->icon,
            'start_date'   => $p->start_date?->format('Y-m-d'),
            'end_date'     => $p->end_date?->format('Y-m-d'),
            'budget_total' => $p->budget_total !== null ? number_format((float) $p->budget_total, 4, '.', '') : null,
            'created_at'   => $p->created_at?->toIso8601String(),
        ];
    }

    private function presentTask(ProjectTask $t): array
    {
        return [
            'id'             => $t->id,
            'parent_task_id' => $t->parent_task_id,
            'title'          => $t->title,
            'description'    => $t->description,
            'status'         => $t->status,
            'priority'       => $t->priority,
            'assignee_user_id' => $t->assignee_user_id,
            'due_date'       => $t->due_date?->format('Y-m-d'),
            'start_date'     => $t->start_date?->format('Y-m-d'),
            'is_milestone'   => $t->is_milestone,
            'completed_at'   => $t->completed_at?->toIso8601String(),
            'position'       => $t->position,
        ];
    }

    private function resolveAssignee(Request $request, $household, mixed $assigneeId): ?User
    {
        if ($assigneeId === null || $assigneeId === '') {
            return null;
        }

        $assignee = User::where('id', $assigneeId)->firstOrFail();
        // L'appartenance au foyer est reverifiée par le service (404 ici si utilisateur inexistant).
        return $assignee;
    }

    /** @return array<string, array<int, mixed>> */
    private function projectRules(bool $forUpdate): array
    {
        $required = $forUpdate ? 'sometimes' : 'required';

        return [
            'name'         => [$required, 'string', 'max:150'],
            'description'  => ['nullable', 'string', 'max:5000'],
            'status'       => ['nullable', 'in:' . implode(',', Project::STATUSES)],
            'priority'     => ['nullable', 'in:' . implode(',', Project::PRIORITIES)],
            'kind'         => ['nullable', 'in:' . implode(',', Project::KINDS)],
            'category'     => ['nullable', 'string', 'max:100'],
            'tags'         => ['nullable', 'array', 'max:20'],
            'tags.*'       => ['string', 'max:30'],
            'color'        => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'icon'         => ['nullable', 'string', 'max:50'],
            'start_date'   => ['nullable', 'date'],
            'end_date'     => ['nullable', 'date'],
            'budget_total' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], // decimal(18,4)
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function taskRules(bool $forUpdate): array
    {
        $prefix = $forUpdate ? ['sometimes'] : [];

        return [
            'title'            => array_merge($prefix, ['string', 'max:200']),
            'description'      => ['nullable', 'string', 'max:5000'],
            'status'           => ['nullable', 'in:' . implode(',', ProjectTask::STATUSES)],
            'priority'         => ['nullable', 'in:' . implode(',', ProjectTask::PRIORITIES)],
            'assignee_user_id' => ['nullable', 'integer'],
            'due_date'         => ['nullable', 'date'],
            'start_date'       => array_merge($prefix, ['nullable', 'date']),
            'is_milestone'     => ['nullable', 'boolean'],
            'position'         => ['nullable', 'integer', 'min:0', 'max:100000'],
            'parent_task_id'   => ['nullable', 'uuid'],
        ];
    }
}
