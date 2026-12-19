<?php

namespace App\Console\Commands;

use App\Models\Household;
use App\Models\Loan;
use App\Services\LoanChargeSyncService;
use Illuminate\Console\Command;

class SyncLoanCharges extends Command
{
    protected $signature = 'loans:sync-charges';

    protected $description = 'Rattrapage : synchronise tous les crédits existants vers des charges fixes mensuelles (sans double saisie)';

    public function handle(LoanChargeSyncService $sync): int
    {
        $created = 0;
        $updated = 0;
        $errors = 0;

        foreach (Household::all() as $household) {
            foreach (Loan::where('household_id', $household->id)->get() as $loan) {
                try {
                    $hadLink = (bool) $loan->subscription_id;
                    $sync->sync($loan);
                    if (!$hadLink && $loan->subscription_id) { $created++; } else { $updated++; }
                } catch (\Throwable $e) {
                    $errors++;
                    $this->error("Prêt #{$loan->id} (« {$loan->name} ») : " . $e->getMessage());
                }
            }
        }

        $this->info(sprintf('Créations: %d · Mises à jour: %d · Erreurs: %d', $created, $updated, $errors));
        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
