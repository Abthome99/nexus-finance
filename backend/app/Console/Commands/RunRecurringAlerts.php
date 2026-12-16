<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Services\RecurringAlertService;
use Illuminate\Console\Command;

class RunRecurringAlerts extends Command
{
    protected $signature = 'nexus:recurring-alerts {--household=}';

    protected $description = 'Génère les alertes récurrentes du jour (échéances, essais, hausses, doubles prélèvements).';

    public function handle(RecurringAlertService $service): int
    {
        $query = Household::query();
        if ($id = $this->option('household')) {
            $query->where('id', $id);
        }

        $total = 0;
        foreach ($query->get() as $h) {
            $total += $service->generateForHousehold($h);
        }

        $this->info("Alertes générées : {$total}");
        return self::SUCCESS;
    }
}
