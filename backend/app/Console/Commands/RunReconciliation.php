<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Services\ReconciliationService;
use Illuminate\Console\Command;

class RunReconciliation extends Command
{
    protected $signature = 'reconciliation:run';

    protected $description = 'Rapprochement nocturne automatique : matching des mensualités avec les transactions (certaines appliquées, probables en attente de confirmation)';

    public function handle(ReconciliationService $recon): int
    {
        $totalAuto = 0;
        $totalPending = 0;
        $errors = 0;

        foreach (Household::all() as $household) {
            try {
                $r = $recon->run((string) $household->id);
                $totalAuto += $r['auto_matched'];
                $totalPending += $r['pending'];
                $this->info(sprintf('%s : %d rapprochement(s) auto, %d en attente', $household->name, $r['auto_matched'], $r['pending']));
            } catch (\Throwable $e) {
                $errors++;
                $this->error($household->name . ' : ' . $e->getMessage());
            }
        }

        $this->info(sprintf('TOTAL : %d rapprochement(s) automatique(s), %d en attente, %d erreur(s)', $totalAuto, $totalPending, $errors));
        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
