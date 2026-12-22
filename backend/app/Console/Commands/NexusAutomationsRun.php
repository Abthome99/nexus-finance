<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Services\AutomationService;
use Illuminate\Console\Command;

class NexusAutomationsRun extends Command
{
    protected $signature = 'nexus:automations:run';
    protected $description = 'Évalue toutes les règles d’automatisation actives pour chaque foyer (planifié par systemd).';

    public function handle(AutomationService $automation): int
    {
        $totals = ['fired' => 0, 'skipped' => 0, 'failed' => 0];
        $households = Household::query()->get();

        foreach ($households as $h) {
            try {
                $r = $automation->runForHousehold((string) $h->id);
                $totals['fired'] += (int) $r['fired'];
                $totals['skipped'] += (int) $r['skipped'];
                $totals['failed'] += (int) $r['failed'];
            } catch (\Throwable $e) {
                $this->components->error('Foyer ' . $h->id . ' : ' . mb_substr($e->getMessage(), 0, 120));
                $totals['failed']++;
            }
        }

        $this->components->info(sprintf(
            'Automatisations : %d déclenchée(s), %d ignorée(s), %d échec(s) — %d foyer(s) évalué(s).',
            $totals['fired'], $totals['skipped'], $totals['failed'], $households->count()
        ));

        return $totals['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}