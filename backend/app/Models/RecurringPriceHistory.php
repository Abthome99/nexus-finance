<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Historique des variations de tarif d'une charge / abonnement.
 * Alimenté automatiquement à chaque modification du montant : permet la
 * détection « augmentation de prix » (spec §10/§13) sans jamais écraser l'historique.
 */
class RecurringPriceHistory extends Model
{
    /** Nom exact de la table (pas d'inflection automatique au pluriel). */
    protected $table = 'recurring_price_history';

    protected $fillable = [
        'household_id', 'subscription_id', 'effective_from',
        'old_amount', 'new_amount', 'reason',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'old_amount' => 'decimal:2',
        'new_amount' => 'decimal:2',
    ];

    public function subscription(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
