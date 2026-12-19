<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\Subscription;

class LoanChargeSyncService
{
    /**
     * Source unique de vérité pour la synchronisation crédit → charge fixe.
     * - Crédit actif   → crée/met à jour une « Charge fixe » mensuelle (montant = mensualité + assurance).
     * - Modification   → montant ET date de prélèvement répercutés automatiquement, sans double saisie.
     * - Clôture        → archive la charge liée (disparaît des totaux actifs, historique conservé).
     */
    public function sync(Loan $loan): void
    {
        $monthly = $loan->monthly_payment !== null
            ? (float) $loan->monthly_payment
            : (new AmortizationService())->monthlyPayment(
                (float) $loan->principal,
                (float) ($loan->interest_rate ?? 0),
                max(1, (int) $loan->duration_months)
            );
        $amount = round($monthly + (float) ($loan->insurance_monthly ?? 0), 2);

        // Clôture / prépayé : on archive la charge liée, sans jamais créer.
        if ($loan->status !== 'active') {
            if ($loan->subscription_id) {
                Subscription::where('id', $loan->subscription_id)
                    ->where('household_id', $loan->household_id)
                    ->update(['status' => Subscription::STATUS_ARCHIVED]);
            }
            return;
        }

        $due = $this->computeNextDueDate($loan);

        if ($loan->subscription_id) {
            Subscription::where('id', $loan->subscription_id)
                ->where('household_id', $loan->household_id)
                ->update([
                    'name' => 'Crédit — ' . $loan->name,
                    'amount' => $amount,
                    'status' => Subscription::STATUS_ACTIVE,
                    // Toute modification de la date de prélèvement est répercutée.
                    'next_due_date' => $due,
                ]);
            return;
        }

        $subscription = Subscription::create([
            'household_id' => $loan->household_id,
            'name' => 'Crédit — ' . $loan->name,
            'kind' => Subscription::KIND_CHARGE,
            'frequency' => 'monthly',
            'amount' => $amount,
            'currency' => 'EUR',
            'status' => Subscription::STATUS_ACTIVE,
            'first_charge' => $due,
            'next_due_date' => $due,
            'notes' => 'Géré automatiquement depuis le module Crédits (prêt #' . $loan->id . ').',
        ]);

        $loan->update(['subscription_id' => $subscription->id]);
    }

    /**
     * Prochaine échéance : jour de prélèvement si défini (1-31), sinon start_date
     * puis avance mensuelle jusqu'à une date future — règle simple et prévisible.
     */
    private function computeNextDueDate(Loan $loan): string
    {
        $today = new \DateTimeImmutable('today');
        $start = $loan->start_date?->format('Y-m-d') ?? 'first day of this month';

        if (!empty($loan->due_day)) {
            $day = max(1, min(31, (int) $loan->due_day));
            $monthAnchor = (new \DateTimeImmutable($start))->modify('first day of this month');
            for ($i = 0; $i < 36; $i++) {
                $y = (int) $monthAnchor->format('Y');
                $m = (int) $monthAnchor->format('n');
                $d = min($day, (int) $monthAnchor->format('t'));
                $candidate = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $d));
                if ($candidate >= $today && $candidate >= new \DateTimeImmutable("$start 00:00")) {
                    return $candidate->format('Y-m-d');
                }
                $monthAnchor = $monthAnchor->modify('+1 month');
            }
        }

        // Sans jour de prélèvement : comportement historique du contrôleur.
        $due = new \DateTimeImmutable($start);
        $guard = 0;
        while ($due < $today && $guard < 372) {
            $due = $due->modify('+1 month');
            $guard++;
        }
        return $due->format('Y-m-d');
    }
}
