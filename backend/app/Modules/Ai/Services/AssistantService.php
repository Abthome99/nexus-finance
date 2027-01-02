<?php

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Models\AiConversation;
use App\Modules\Ai\Models\AiMessage;
use App\Modules\Projects\Models\Project;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Assistant IA local (Module 17) — Ollama EXCLUSIVEMENT (aucune API cloud).
 * Garde-fous du cahier des charges :
 * - L'IA n'accède JAMAIS librement à la base ni n'exécute de SQL arbitraire :
 *   elle reçoit un CONTEXTE construit par le backend (agrégats métier uniquement).
 * - Outils en Lecture SEULE (balance, dépenses par catégorie, budgets, échéances).
 * - Toute action modifiant des données exige une confirmation explicite de
 *   l'utilisateur : v1 refuse explicitement (message honnête), jamais d'exécution.
 * - Si Ollama est indisponible : réponse d'erreur HONNÊTE, jamais de hallucination.
 */
class AssistantService
{
    private string $baseUrl;
    private string $model;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('ai.ollama_url', 'http://127.0.0.1:11434'), '/');
        $this->model = (string) config('ai.model', 'llama3.1');
    }

    /** Pose une question à l'assistant dans le contexte d'un foyer (conversation persistée).
     *  $project optionnel : contexte LECTURE SEULE du projet (§4A volet 10 — résumé, dépassements, retards). */
    public function ask(Household $household, string $question, ?AiConversation $conversation = null, ?Project $project = null): AiMessage
    {
        if (trim($question) === '') {
            throw new InvalidArgumentException('La question ne peut pas être vide.');
        }

        $conversation ??= AiConversation::create([
            'household_id' => $household->id,
            'title' => $project !== null
                ? 'Projet : '.mb_substr($project->name, 0, 80)
                : mb_substr($question, 0, 150),
            'model' => $this->model,
        ]);

        AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $question,
        ]);

        // Contexte métier LECTURE SEULE construit par le backend (jamais de SQL arbitraire).
        $context = $this->buildReadonlyContext($household);

        if ($project !== null) {
            $context .= "\n\nProjet « {$project->name} » (contexte LECTURE SEULE fourni par le backend) :\n"
                .$this->buildProjectContext($project);
        }

        $systemPrompt = <<<PROMPT
        Tu es l'assistant financier de NEXUS Finance, application 100 % locale.
        Réponses en français, concises et factuelles.
        Données du foyer (contexte LECTURE SEULE fourni par le backend) :
        {$context}
        Interdictions absolues : exécuter du SQL, modifier des données, inventer des chiffres.
        Si une action d'écriture est demandée, explique qu'une confirmation explicite est requise
        et qu'elle n'est pas exécutée en v1. Si les données sont insuffisantes, dis-le honnêtement.
        PROMPT;

        try {
            $response = Http::timeout(120)
                ->post($this->baseUrl.'/api/chat', [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ...$conversation->messages()->where('role', '!=', 'system')->get()
                            ->map(fn (AiMessage $m) => ['role' => $m->role, 'content' => $m->content])->all(),
                    ],
                    'stream' => false,
                ]);

            if (!$response->successful()) {
                throw new RuntimeException('Ollama a répondu '.$response->status().' — assistant indisponible.');
            }

            $content = (string) data_get($response->json(), 'message.content', '');
            if (trim($content) === '') {
                throw new RuntimeException('Réponse Ollama vide — aucune hallucination servie.');
            }
        } catch (\Throwable $e) {
            // Réponse honnête : l'assistant n'invente jamais de réponse quand le moteur local est absent.
            $message = AiMessage::create([
                'ai_conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => "Assistant indisponible : ".$e->getMessage().". (Moteur Ollama local requis — aucune donnée n'est envoyée vers un service cloud.)",
                'meta' => ['model' => $this->model, 'error' => true],
            ]);

            return $message;
        }

        return AiMessage::create([
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $content,
            'meta' => ['model' => $this->model],
        ]);
    }

    /**
     * Contexte LECTURE SEULE d'un projet (§4A volet 10) : budget prévisionnel vs réel,
     * progression, retards, principales dépenses par catégorie — agrégats uniquement.
     */
    private function buildProjectContext(Project $project): string
    {
        $service = app(\App\Modules\Projects\Services\ProjectService::class);
        $budget = $service->budgetView($project);
        $progress = $service->progress($project);

        $lines = [
            'Statut : '.$project->status.' — progression '.$progress['percent'].' % ('
                .$progress['done'].'/'.$progress['total'].' tâches faites, '.$progress['overdue']." en retard)",
            'Budget prévisionnel : '.($budget['planned'] ?? 'non saisi').' EUR ; dépensé : '.$budget['spent']
                .' EUR ; restant : '.($budget['remaining'] ?? 'n/a'),
        ];

        $transactions = Transaction::query()
            ->where('household_id', $project->household_id)
            ->where('project_id', $project->id)
            ->where('type', 'depense')
            ->get(['category', 'amount']);

        $byCategory = [];
        foreach ($transactions as $tx) {
            $key = trim((string) $tx->category) !== '' ? trim((string) $tx->category) : '(sans catégorie)';
            $byCategory[$key] = bcadd($byCategory[$key] ?? '0.0000', number_format((float) $tx->amount, 4, '.', ''), 4);
        }
        uasort($byCategory, fn (string $a, string $b) => bccomp($a, $b, 4));

        if ($byCategory === []) {
            $lines[] = 'Aucune dépense rattachée au projet.';
        } else {
            foreach (array_slice($byCategory, 0, 5, true) as $category => $amount) {
                $lines[] = 'Dépenses — '.$category.' : '.number_format((float) $amount, 4, '.', '');
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Contexte LECTURE SEULE : agrégats du foyer uniquement (jamais de ligne brute en v1,
     * jamais de SQL arbitraire exposé au modèle).
     */
    private function buildReadonlyContext(Household $household): string
    {
        $dashboard = app(\App\Modules\Reports\Services\DashboardService::class)->build($household);

        $lines = [
            'Solde total : '.$dashboard['total_balance'].' EUR',
            'Revenus du mois : '.$dashboard['income_this_month'].' EUR',
            'Dépenses du mois : '.$dashboard['expense_this_month'].' EUR',
            'Reste à vivre : '.$dashboard['reste_a_vivre'].' EUR',
            'Charges fixes du mois : '.$dashboard['fixed_charges_this_month'].' EUR',
            'Épargne cumulée : '.$dashboard['savings_total'].' EUR',
        ];

        foreach (collect($dashboard['budget_alerts'] ?? [])->take(5) as $alert) {
            $lines[] = sprintf('Alerte budget « %s » : %s%% consommé (%s).', $alert['name'], $alert['percent'], $alert['alert']);
        }

        return implode("\n", $lines);
    }
}