<?php

namespace App\Services;

class SubscriptionService
{
    /**
     * Prochaine date d'échéance calculée selon la fréquence.
     * Utilisée par les rappels (Étape 14) et le suivi des abonnements oubliés.
     */
    public static function nextDue(string $firstChargeDate, string $frequency): \DateTime
    {
        $date = new \DateTime($firstChargeDate);
        return match ($frequency) {
            'daily' => $date->modify('+1 day'),
            'weekly' => $date->modify('+7 days'),
            'monthly' => $date->modify('first day of next month')->setTime(0, 0),
            'yearly' => $date->modify('first day of january next year')->setTime(0, 0),
            default => throw new \InvalidArgumentException("Fréquence inconnue : {$frequency}"),
        };
    }

    /** Coût annualisé d'un abonnement — pour détection des abonnements « oubliés » / coûteux. */
    public static function yearlyCost(float $amount, string $frequency): float
    {
        return match ($frequency) {
            'daily' => round($amount * 365, 2),
            'weekly' => round($amount * 52, 2),
            'monthly' => round($amount * 12, 2),
            'yearly' => $amount,
        };
    }
}
