<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Services\RecurringScheduler;
use Illuminate\Console\Command;

class GenerateOccurrences extends Command
{
    protected $signature = 'nexus:occurrences:generate
                            {--household= : Restreindre à un foyer}
                            {--days=365 : Horizon en jours (défaut 12 mois)}';

    protected $description = 'Génère les échéances récurrentes manquantes (idempotent) pour chaque foyer actif.';

    public function handle(RecurringScheduler $scheduler): int
    {
        $horizon = max(1, min((int) $this->option('days'), 3650));
        $service = new RecurringScheduler($horizon);
        $total = 0;

        $query = Household::query();
        if ($id = $this->option('household')) {
            $query->where('id', $id);
        }

        foreach ($query->get() as $household) {
            $n = $service->generateForHousehold($household);
            $total += $n;
            if ($n > 0) {
                $this->info(sprintf('foyer %s : +%d échéance(s)', substr((string) $household->id, 0, 8), $n));
            }
        }

        $this->info(sprintf('Génération terminée : %d nouvelle(s) échéance(s) sur horizon %d j.', $total, $horizon));
        return self::SUCCESS;
    }
}
