<?php

namespace App\Services;

class AutomationService
{
    /**
     * Évalue une règle d'automatisation et retourne si elle se déclenche.
     *
     * @param array $trigger  {type: string, params: array}
     * @param float $currentValue Valeur courante (solde, %, jours...)
     */
    public static function evaluate(array $trigger, float $currentValue): bool
    {
        switch ($trigger['type']) {
            case 'balance_below':
                return $currentValue < ($trigger['params']['threshold'] ?? 0);
            case 'balance_above':
                return $currentValue > ($trigger['params']['threshold'] ?? 0);
            case 'budget_percent_exceeded': // ex. seuil 80 ou 100 %
                return $currentValue >= ($trigger['params']['percent'] ?? 80);
            case 'due_date_within_days':
                return $currentValue <= ($trigger['params']['days'] ?? 7); // currentValue = jours restants
            default:
                throw new \InvalidArgumentException("Trigger inconnu : {$trigger['type']}");
        }
    }

    /** Exécute les actions d'une règle déclenchée + journalise la run. */
    public function executeRule(\App\Models\AutomationRule $rule, array $context): void
    {
        foreach ($rule->actions as $action) {
            match ($action['type']) {
                'notification' => $this->notify($rule->household_id, $action),
                default => \Log::warning("Action d'automatisation inconnue : {$action['type']}"),
            };
        }

        \App\Models\AutomationRun::create([
            'rule_id' => $rule->id,
            'status' => 'triggered',
            'context' => $context,
            'run_at' => now(),
        ]);

        $rule->update(['last_run_at' => now()]);
    }

    private function notify(string $householdId, array $action): void
    {
        \App\Models\Notification::create([
            'household_id' => $householdId,
            'type' => $action['params']['type'] ?? 'anomaly',
            'title' => $action['params']['title'] ?? 'Alerte NEXUS',
            'body' => $action['params']['message'] ?? '',
        ]);
    }
}
