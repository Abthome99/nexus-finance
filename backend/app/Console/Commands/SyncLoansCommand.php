<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Models\Subscription;
use App\Services\AmortizationService;
use Illuminate\Console\Command;

class SyncLoansCommand extends Command
{
    protected $signature = 'nexus:loans:sync';

    protected $description = 'Crée/répare la charge récurrente mensuelle de chaque crédit actif.';

    public function handle(AmortizationService $amort): int
    {
        $created = 0; $updated = 0;

        foreach (Loan::where('status', 'active')->get() as $loan) {
            $existing = $loan->subscription_id ? Subscription::find($loan->subscription_id) : null;
            $monthly = $loan->monthly_payment !== null
                ? (float) $loan->monthly_payment
                : $amort->monthlyPayment((float) $loan->principal, (float) ($loan->interest_rate ?? 0), (int) $loan->duration_months);
            $amount = round($monthly + (float) ($loan->insurance_monthly ?? 0), 2);

            if ($existing) {
                $existing->update(['name' => 'Crédit — ' . $loan->name, 'amount' => $amount]);
                $updated++;
                continue;
            }

            $due = new \DateTimeImmutable($loan->start_date?->format('Y-m-d') ?? 'today');
            $guard = 0;
            while ($due < new \DateTimeImmutable('today') && $guard < 372) { $due = $due->modify('+1 month'); $guard++; }

            $sub = Subscription::create([
                'household_id' => $loan->household_id,
                'name' => 'Crédit — ' . $loan->name,
                'kind' => Subscription::KIND_CHARGE,
                'frequency' => 'monthly',
                'amount' => $amount,
                'currency' => 'EUR',
                'status' => Subscription::STATUS_ACTIVE,
                'first_charge' => $due->format('Y-m-d'),
                'next_due_date' => $due->format('Y-m-d'),
                'notes' => 'Géré automatiquement depuis le module Crédits (prêt #' . $loan->id . ').',
            ]);
            $loan->update(['subscription_id' => $sub->id]);
            $created++;
        }

        $this->info("Synchronisation prêts → charges : {$created} créée(s), {$updated} mise(s) à jour.");
        return self::SUCCESS;
    }
}
