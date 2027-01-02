<?php

namespace App\Modules\Automation\Console;

use App\Modules\Automation\Services\AutomationService;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Console\Command;

/**
 * Exécution nocturne/planifiée des automatisations pour TOUS les foyers.
 * À planifier via scheduler Laravel (ou cron/systemd comme sur la VM) :
 *   * * * * * cd /path && php artisan schedule:run  → nexus:automations:run toutes les 15 min.
 * Idempotence garantie par cooldown + journal automation_runs.
 */
class RunAutomations extends Command
{
    protected $signature = 'nexus:automations:run';

    protected $description = 'Évalue les règles d\'automatisation de tous les foyers (notification interne uniquement)';

    public function handle(AutomationService $service): int
    {
        $households = Household::query()->get();
        $totalTriggered = 0;

        foreach ($households as $household) {
            try {
                $summary = $service->runFor($household);
                $totalTriggered += $summary['triggered'];
                $this->line(sprintf('%s : %d évaluée(s), %d déclenchée(s), %d cooldown, %d sans déclenchement',
                    $household->name, $summary['evaluated'], $summary['triggered'], $summary['cooldown'], $summary['no_trigger']));
            } catch (\Throwable $e) {
                // Erreurs non bloquantes : un foyer en échec ne doit pas stopper les autres.
                $this->error(sprintf('%s : ERREUR %s', $household->name, $e->getMessage()));
            }
        }

        $this->info("Terminé. Total déclenchements : {$totalTriggered} sur {$households->count()} foyer(s).");

        return self::SUCCESS;
    }
}