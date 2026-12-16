<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    protected $fillable = ['household_id', 'category_id', 'period_start', 'period_end', 'amount_limit', 'warn_at_percent'];

    /** Pourcentage de consommation du budget sur la période courante. */
    public function consumptionPercent(): float
    {
        return 0.0; // branché sur agrégat des dépenses période (étape transactions)
    }

    /** Déclenche une alerte si le seuil d'avertissement est franchi. */
    public function shouldAlert(float $consumed, ?array &$alert = null): bool
    {
        if ($this->amount_limit <= 0) return false;
        $pct = round($consumed / (float) $this->amount_limit * 100);
        $alert = ['percent' => $pct];

        if ($pct >= 100) { $alert['level'] = 'exceeded'; return true; }
        if ($pct >= (float) $this->warn_at_percent) { $alert['level'] = 'warning'; return true; }

        return false;
    }
}
