<?php

namespace App\Modules\Projects\Services;

use App\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectTask;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Service Projets (§4A) — logique métier :
 * - Progression réelle calculée depuis les tâches (jamais de valeur inventée).
 * - Budget : prévisionnel (saisie) vs dépense RÉELLE via transactions rattachées (project_id),
 *   en décimal bcmath ; vocabulaire d'alerte identique aux budgets (seuil_50/75/90, depassé).
 * - Duplication : copie projet + tâches (pas les transactions — règle 6, pas de double comptabilisation).
 * - Isolation foyer systématique sur chaque lecture/écriture (règle 3).
 */
class ProjectService
{
    public const ALERT_THRESHOLDS = [50, 75, 90]; // mêmes seuils que BudgetTracker

    public function create(Household $household, array $data): Project
    {
        return Project::create([
            'household_id' => $household->id,
            'name'         => $data['name'],
            'description'  => $data['description'] ?? null,
            'status'       => $data['status'] ?? 'planifie',
            'priority'     => $data['priority'] ?? 'normale',
            'kind'         => $data['kind'] ?? 'personnel',
            'category'     => $data['category'] ?? null,
            'tags'         => $data['tags'] ?? null,
            'color'        => $data['color'] ?? null,
            'icon'         => $data['icon'] ?? null,
            'start_date'   => $data['start_date'] ?? null,
            'end_date'     => $data['end_date'] ?? null,
            'budget_total' => $data['budget_total'] ?? null,
        ]);
    }

    public function update(Project $project, array $data): Project
    {
        $project->fill(array_filter(
            $data,
            fn ($v) => $v !== null && $v !== [],
            ARRAY_FILTER_USE_BOTH
        ));
        $project->save();

        return $project->fresh();
    }

    /** Duplication : métadonnées + tâches copiées ; JAMAIS les transactions ni le budget réalisé. */
    public function duplicate(Project $project): Project
    {
        return DB::transaction(function () use ($project): Project {
            $copy = $this->create($project->household, [
                'name'         => mb_substr($project->name . ' (copie)', 0, 150),
                'description'  => $project->description,
                'status'       => 'planifie', // repart du cycle, jamais recopier 'archive'
                'priority'     => $project->priority,
                'kind'         => $project->kind,
                'category'     => $project->category,
                'tags'         => $project->tags,
                'color'        => $project->color,
                'icon'         => $project->icon,
                'start_date'   => $project->start_date?->toDateString(),
                'end_date'     => $project->end_date?->toDateString(),
                'budget_total' => $project->budget_total !== null ? (string) $project->budget_total : null,
            ]);

            foreach ($project->tasks()->orderBy('position')->get() as $task) {
                ProjectTask::create([
                    'household_id'     => $project->household_id,
                    'project_id'       => $copy->id,
                    'parent_task_id'   => null, // v1 : structure à plat copiée (pas de recopage hiérarchique)
                    'title'            => $task->title,
                    'description'      => $task->description,
                    'status'           => 'a_faire', // la copie repart à faire — jamais recopier l'état
                    'priority'         => $task->priority,
                    'assignee_user_id' => $task->assignee_user_id,
                    'due_date'         => $task->due_date?->toDateString(),
                    'start_date'       => $task->start_date?->toDateString(),
                    'is_milestone'     => $task->is_milestone,
                    'position'         => $task->position,
                ]);
            }

            return $copy;
        });
    }

    public function delete(Project $project): void
    {
        // Les transactions rattachées SURVIVENT (FK nullOnDelete) : jamais de perte comptable.
        $project->delete();
    }

    /**
     * Progression réelle : % tâches faites + tâche en retard (échéance passée, non faite).
     * @return array{total: int, done: int, percent: string, overdue: int}
     */
    public function progress(Project $project): array
    {
        $tasks = $project->tasks()->get();
        $total = $tasks->count();
        $done = $tasks->where('status', 'fait')->count();
        $today = now()->toDateString();
        $overdue = $tasks->filter(
            fn (ProjectTask $t) => $t->status !== 'fait' && $t->due_date !== null && $t->due_date->toDateString() < $today
        )->count();

        $percent = $total > 0
            ? number_format((float) bcdiv((string) $done, (string) $total, 6) * 100, 2, '.', '')
            : '0.00';

        return ['total' => $total, 'done' => $done, 'percent' => $percent, 'overdue' => $overdue];
    }

    /**
     * Budget projet : prévisionnel vs dépense RÉELLE des transactions rattachées (type depense),
     * bcmath strict ; seuils d'alerte 50/75/90 + depassé (vocabulaire commun aux budgets).
     * @return array{planned: string|null, spent: string, remaining: string|null, percent: string|null, alert: string|null}
     */
    public function budgetView(Project $project): array
    {
        $spent = Transaction::query()
            ->where('household_id', $project->household_id)
            ->where('project_id', $project->id)
            ->where('type', 'depense')
            ->sum('amount'); // somme SQL sur decimal(18,4) : pas de flottant

        $spentStr = number_format((float) $spent, 4, '.', '');
        $planned = $project->budget_total !== null ? number_format((float) $project->budget_total, 4, '.', '') : null;

        if ($planned === null) {
            // Honnêteté : pas de prévision saisie → jamais de pourcentage inventé.
            return ['planned' => null, 'spent' => $spentStr, 'remaining' => null, 'percent' => null, 'alert' => null];
        }

        $remaining = bcsub($planned, $spentStr, 4);
        $percent = $planned !== '0.0000'
            ? number_format((float) bcdiv($spentStr, $planned, 6) * 100, 2, '.', '')
            : '0.00';

        $alert = null;
        if (bccomp($spentStr, $planned, 4) > 0) {
            $alert = 'depassé';
        } else {
            foreach (array_reverse(self::ALERT_THRESHOLDS) as $seuil) {
                if (bccomp($percent, (string) $seuil, 2) >= 0) {
                    $alert = 'seuil_' . $seuil;
                    break;
                }
            }
        }

        return ['planned' => $planned, 'spent' => $spentStr, 'remaining' => $remaining, 'percent' => $percent, 'alert' => $alert];
    }

    /** Vue générale (volet 1) : compteurs par statut/kind + budgets + progression agrégée. */
    public function overview(Household $household): array
    {
        $projects = Project::where('household_id', $household->id)->get();

        $byStatus = [];
        foreach (Project::STATUSES as $s) {
            $byStatus[$s] = $projects->where('status', $s)->count();
        }
        $byKind = [];
        foreach (Project::KINDS as $k) {
            $byKind[$k] = $projects->where('kind', $k)->count();
        }

        $active = $projects->whereNotIn('status', ['archive', 'termine']);
        $totalBudget = '0.0000';
        foreach ($active as $p) {
            if ($p->budget_total !== null) {
                $totalBudget = bcadd($totalBudget, number_format((float) $p->budget_total, 4, '.', ''), 4);
            }
        }

        return [
            'projects_count' => $projects->count(),
            'by_status'      => $byStatus,
            'by_kind'        => $byKind,
            'active_count'   => $active->count(),
            'total_budget'   => $totalBudget,
        ];
    }

    /** Tâches d'un projet, avec auteur des commentaires (traçabilité volet 5). */
    public function tasksWithComments(Project $project): array
    {
        $tasks = $project->tasks()->with('comments.author:id,name')->orderBy('position')->orderBy('created_at')->get();

        return $tasks->map(fn (ProjectTask $t) => [
            'id'          => $t->id,
            'parent_task_id' => $t->parent_task_id,
            'title'       => $t->title,
            'description' => $t->description,
            'status'      => $t->status,
            'priority'    => $t->priority,
            'assignee'    => $t->assignee_user_id ? User::find($t->assignee_user_id)?->name : null,
            'due_date'    => $t->due_date?->format('Y-m-d'),
            'is_milestone' => $t->is_milestone,
            'completed_at' => $t->completed_at?->toIso8601String(),
            'position'    => $t->position,
            'comments'    => $t->comments->map(fn ($c) => [
                'id'     => $c->id,
                'body'   => $c->body,
                'author' => $c->author?->name,
                'created_at' => $c->created_at?->toIso8601String(),
            ])->values(),
        ])->all();
    }

    /** Création de tâche — responsable doit être membre du foyer (isolation). */
    public function createTask(Household $household, Project $project, array $data, ?User $assignee = null): ProjectTask
    {
        if ($assignee !== null) {
            $isMember = \App\Modules\Workspaces\Models\HouseholdMember::query()
                ->where('household_id', $household->id)
                ->where('user_id', $assignee->id)
                ->exists();
            if (!$isMember) {
                throw new InvalidArgumentException('Le responsable doit être membre du foyer.');
            }
        }

        return ProjectTask::create([
            'household_id'     => $household->id,
            'project_id'       => $project->id,
            'parent_task_id'   => $data['parent_task_id'] ?? null,
            'title'            => $data['title'],
            'description'      => $data['description'] ?? null,
            'status'           => $data['status'] ?? 'a_faire',
            'priority'         => $data['priority'] ?? 'normale',
            'assignee_user_id' => $assignee?->id,
            'due_date'         => $data['due_date'] ?? null,
            'start_date'       => $data['start_date'] ?? null,
            'is_milestone'     => $data['is_milestone'] ?? false,
            'position'         => $data['position'] ?? 0,
            // Horodatage de complétion : posé côté serveur uniquement (jamais accepté du client).
            'completed_at'     => ($data['status'] ?? 'a_faire') === 'fait' ? now() : null,
        ]);
    }

    /**
     * Budget détaillé (volet 4) : lignes de prévision PAR CATÉGORIE comparées au réel des
     * transactions rattachées (même catégorie, comparaison insensible à la casse/espaces),
     * financements du projet, et imprévus = dépenses hors toute ligne de prévision.
     * Bcmath strict ; jamais de pourcentage inventé quand la référence manque (honnêteté).
     * @return array{global: array, lines: array, unexpected_total: string|null, financings: array, financed_total: string, funding_gap: string|null}
     */
    public function budgetDetail(Project $project): array
    {
        $lines = $project->budgetLines()->orderBy('category')->get();

        // Réel par catégorie normalisée (dépenses rattachées uniquement).
        $linked = Transaction::query()
            ->where('household_id', $project->household_id)
            ->where('project_id', $project->id)
            ->where('type', 'depense')
            ->get(['category', 'amount']);

        $byCategory = [];
        foreach ($linked as $tx) {
            $key = mb_strtolower(trim((string) $tx->category));
            if ($key === '') {
                $key = '(sans catégorie)';
            }
            $byCategory[$key] = bcadd($byCategory[$key] ?? '0.0000', number_format((float) $tx->amount, 4, '.', ''), 4);
        }

        $lineViews = [];
        foreach ($lines as $line) {
            $key = mb_strtolower(trim($line->category));
            $spent = $byCategory[$key] ?? '0.0000';
            unset($byCategory[$key]); // la ligne absorbe sa catégorie : le solde part aux imprévus

            $planned = number_format((float) $line->planned, 4, '.', '');
            $percent = $planned !== '0.0000'
                ? number_format((float) bcdiv($spent, $planned, 6) * 100, 2, '.', '')
                : '0.00';

            $lineViews[] = [
                'id'        => $line->id,
                'category'  => $line->category,
                'planned'   => $planned,
                'spent'     => $spent,
                'remaining' => bcsub($planned, $spent, 4),
                'percent'   => $percent,
                'over'      => bccomp($spent, $planned, 4) > 0,
            ];
        }

        // Imprévus : ce qui reste après affectation aux lignes (catégories sans prévision).
        // Sans ligne de référence aucune comparaison n'est honnête → null, jamais 0 invented.
        $unexpected = '0.0000';
        foreach ($byCategory as $spent) {
            $unexpected = bcadd($unexpected, $spent, 4);
        }

        $financings = $project->financings()->orderBy('created_at')->get();
        $financedTotal = '0.0000';
        foreach ($financings as $financing) {
            $financedTotal = bcadd($financedTotal, number_format((float) $financing->amount, 4, '.', ''), 4);
        }

        return [
            'global'           => $this->budgetView($project),
            'lines'            => $lineViews,
            'unexpected_total' => $lines->isEmpty() ? null : $unexpected, // pas de référence saisie → pas de calcul inventé
            'financings'       => $financings->map(fn ($f) => [
                'id'        => $f->id,
                'kind'      => $f->kind,
                'label'     => $f->label,
                'amount'    => number_format((float) $f->amount, 4, '.', ''),
                'funded_on' => $f->funded_on?->format('Y-m-d'),
            ])->all(),
            'financed_total'   => $financedTotal,
            'funding_gap'      => $project->budget_total !== null
                ? bcsub(number_format((float) $project->budget_total, 4, '.', ''), $financedTotal, 4)
                : null, // budget non saisi → écart de financement non calculable honnêtement
        ];
    }

    /**
     * Planning (volet 6) : vue chronologique des tâches (début = start_date sinon création),
     * retards (échéance passée, non faite), jalons, échéances des 7 prochains jours (rappels).
     * @return array{tasks: array, overdue_count: int, upcoming_7d: array, range: array{start: string, end: string}}
     */
    public function planning(Project $project): array
    {
        $today = now()->toDateString();
        $inWeek = now()->addDays(7)->toDateString();

        $rows = [];
        foreach ($project->tasks()->get() as $task) {
            $start = $task->start_date?->toDateString() ?? $task->created_at?->toDateString();
            $end = $task->due_date?->toDateString();
            $rows[] = [
                'id'          => $task->id,
                'title'       => $task->title,
                'status'      => $task->status,
                'priority'    => $task->priority,
                'is_milestone' => $task->is_milestone,
                'assignee'    => $task->assignee_user_id ? User::find($task->assignee_user_id)?->name : null,
                'start_date'  => $start,
                'due_date'    => $end,
                'overdue'     => $task->status !== 'fait' && $end !== null && $end < $today,
                'completed_at' => $task->completed_at?->toIso8601String(),
            ];
        }

        // Tri chronologique : date de début puis titre (dates ISO comparables lexicalement).
        usort($rows, fn (array $a, array $b) => [(string) ($a['start_date'] ?? ''), mb_strtolower((string) $a['title'])] <=> [(string) ($b['start_date'] ?? ''), mb_strtolower((string) $b['title'])]);

        $upcoming = array_values(array_filter(
            $rows,
            fn (array $r) => $r['status'] !== 'fait' && $r['due_date'] !== null && $r['due_date'] >= $today && $r['due_date'] <= $inWeek
        ));

        $rangeStart = null;
        $rangeEnd = null;
        foreach ($rows as $row) {
            if ($row['start_date'] !== null) {
                $rangeStart = $rangeStart === null ? $row['start_date'] : min($rangeStart, $row['start_date']);
            }
            if ($row['due_date'] !== null) {
                $rangeEnd = $rangeEnd === null ? $row['due_date'] : max($rangeEnd, $row['due_date']);
            }
        }

        return [
            'tasks'         => $rows,
            'overdue_count' => count(array_filter($rows, fn (array $r) => $r['overdue'])),
            'upcoming_7d'   => $upcoming,
            'range'         => ['start' => $rangeStart ?? $today, 'end' => $rangeEnd ?? $today],
        ];
    }
}
