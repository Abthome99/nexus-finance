<?php

namespace App\Services;

use App\Models\Household;
use App\Models\RecurringOccurrence;
use App\Models\Subscription;
use DateTimeImmutable;

class RecurringScheduler
{
    /** Horizon par défaut : 12 mois glissants (décision validée avec l'utilisateur). */
    public function __construct(private int $horizonDays = 365)
    {
    }

    /**
     * Génère de façon IDEMPOTENTE les échéances manquantes d'un foyer,
     * jusqu'à l'horizon. La contrainte UNIQUE (subscription_id, due_date)
     * est le verrou final anti-doublon.
     *
     * @return int nombre de nouvelles échéances créées
     */
    public function generateForHousehold(Household $household): int
    {
        $horizonEnd = (new DateTimeImmutable('today'))->modify("+$this->horizonDays days");

        $subscriptions = Subscription::where('household_id', $household->id)
            ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_TRIAL])
            ->get(['id', 'amount', 'currency', 'next_due_date', 'first_charge', 'frequency',
                   'custom_interval', 'custom_unit']);

        $created = 0;
        $today = new DateTimeImmutable('today');

        foreach ($subscriptions as $sub) {
            // Point de départ : prochaine échéance connue, sinon premier prélèvement,
            // sinon aujourd'hui (charge créée sans date).
            $dueStr = $sub->next_due_date?->format('Y-m-d')
                ?? $sub->first_charge?->format('Y-m-d')
                ?? $today->format('Y-m-d');
            $due = new DateTimeImmutable($dueStr);

            while ($due <= $horizonEnd) {
                $exists = RecurringOccurrence::where('subscription_id', $sub->id)
                    ->whereDate('due_date', $due->format('Y-m-d'))
                    ->exists();

                if (! $exists) {
                    RecurringOccurrence::create([
                        'household_id' => $household->id,
                        'subscription_id' => $sub->id,
                        'due_date' => $due->format('Y-m-d'),
                        'amount' => (string) $sub->amount,
                        'currency' => (string) ($sub->currency ?? 'EUR'),
                        'status' => $due < $today ? RecurringOccurrence::STATUS_OVERDUE
                                   : RecurringOccurrence::STATUS_PLANNED,
                    ]);
                    $created++;
                }

                // Avance d'un cycle complet via l'intervalle réel (instance légère :
                // advanceNextDue ne dépend que de frequency + custom_*).
                $probe = new Subscription([
                    'frequency' => (string) $sub->frequency,
                    'custom_interval' => $sub->custom_interval,
                    'custom_unit' => $sub->custom_unit,
                ]);
                $due = new DateTimeImmutable($probe->advanceNextDue($due->format('Y-m-d')));
            }
        }

        return $created;
    }
}
