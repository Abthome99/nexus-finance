<?php

namespace App\Ai;

/**
 * Registre des tools autorisés pour l'IA locale.
 *
 * GARDE-FOUS (cahier des charges) :
 * - Read-only par défaut : l'IA ne modifie JAMAIS de données sans confirmation humaine.
 * - Whitelist stricte : tout tool non déclaré ici est rejeté.
 * - Jamais de SQL libre, jamais de virement direct.
 */
class ToolRegistry
{
    /** @var array<string, array{name:string, description:string, input_schema:array, requires_confirmation:bool, handler:?string}> */
    private array $tools = [];

    public function register(string $name, string $description, array $inputSchema, bool $requiresConfirmation = false, ?string $handlerClass = null): void
    {
        $this->tools[$name] = [
            'name' => $name,
            'description' => $description,
            'input_schema' => $inputSchema,
            'requires_confirmation' => $requiresConfirmation,
            'handler' => $handlerClass,
        ];
    }

    /** Schémas envoyés à Ollama (format function calling). */
    public function ollamaTools(): array
    {
        return array_map(fn ($t) => [
            'type' => 'function',
            'function' => [
                'name' => $t['name'],
                'description' => $t['description'],
                'parameters' => $t['input_schema'],
            ],
        ], array_values($this->tools));
    }

    /** Un tool modifie-t-il des données ? (= confirmation obligatoire) */
    public function needsConfirmation(string $name): bool
    {
        return $this->tools[$name]['requires_confirmation'] ?? false;
    }

    /** Le tool est-il dans la whitelist ? (rejette tout le reste) */
    public function isAllowed(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    public function get(string $name): ?array
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * Outils de lecture autorisés (branchés sur les services des étapes 5-12).
     */
    public function registerDefaultReadTools(): void
    {
        $this->register('get_spending_summary',
            "Synthèse des dépenses d'un foyer sur une période : total, par catégorie, comparaison.",
            ['type' => 'object', 'properties' => [
                'household_id' => ['type' => 'string'],
                'period_start' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'period_end' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            ], 'required' => ['household_id']]);

        $this->register('analyze_budget',
            "Analyse détaillée d'un budget : consommation, seuils franchis, tendance.",
            ['type' => 'object', 'properties' => [
                'household_id' => ['type' => 'string'],
                'budget_id' => ['type' => 'string'],
            ], 'required' => ['household_id']]);

        $this->register('list_subscriptions',
            "Liste les abonnements actifs avec coût mensuel et annualisé, détecte les oublis.",
            ['type' => 'object', 'properties' => [
                'household_id' => ['type' => 'string'],
            ], 'required' => ['household_id']]);

        $this->register('get_dashboard_summary',
            "Indicateurs consolidés : solde total, revenus/dépenses du mois, taux d'épargne, budgets.",
            ['type' => 'object', 'properties' => [
                'household_id' => ['type' => 'string'],
            ], 'required' => ['household_id']]);

        $this->register('recurring_forecast',
            "Prévision des charges récurrentes : prélèvements attendus sur une horizon, coût mensuel/annuel, subscriptions les plus coûteuses. Lecture seule — aucune résiliation possible.",
            ['type' => 'object', 'properties' => [
                'household_id' => ['type' => 'string'],
                'horizon_days' => ['type' => 'integer', 'description' => 'Jours à anticiper (défaut 30)'],
            ], 'required' => ['household_id']]);
    }
}
