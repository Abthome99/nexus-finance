<?php

namespace App\Services;

class PortfolioService
{
    /**
     * Recalcule le coût moyen pondéré après un rachat partiel ou un achat.
     *
     * @return array{quantity: float, avgCost: float}
     */
    public static function recomputeAverage(float $oldQty, float $oldAvg, float $newQty, float $pricePerUnit): array
    {
        if ($oldQty + $newQty <= 0) {
            return ['quantity' => 0.0, 'avgCost' => 0.0];
        }

        // Coût total cumulé / quantité totale — précision maximale.
        $avg = round(($oldQty * $oldAvg + $newQty * $pricePerUnit) / ($oldQty + $newQty), 6);

        return ['quantity' => round($oldQty + $newQty, 10), 'avgCost' => $avg];
    }

    /** Valorisation instantanée d'une position : quantité × cours actuel. */
    public static function value(float $quantity, float $currentPrice): float
    {
        return round($quantity * $currentPrice, 4);
    }

    /** Plus-value ou moins-value non réalisée (et % de performance). */
    public static function unrealizedPnl(float $quantity, float $avgCost, float $currentPrice): array
    {
        $cost = round($quantity * $avgCost, 2);
        $value = self::value($quantity, $currentPrice);
        $pnl = round($value - $cost, 2);
        $pct = $cost > 0 ? round($pnl / $cost * 100, 2) : 0.0;

        return ['pnl' => $pnl, 'pnl_percent' => $pct];
    }
}
