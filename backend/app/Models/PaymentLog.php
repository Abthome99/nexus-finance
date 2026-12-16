<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ligne d'historique de paiement d'une charge fixe ou d'un abonnement.
 * Créée à chaque « Marquer payé » — seule source de vérité du module 9
 * pour l'historique et les statistiques.
 */
class PaymentLog extends Model
{
    protected $fillable = [
        'subscription_id', 'household_id', 'paid_at', 'amount', 'account_id', 'note',
    ];

    protected $casts = [
        'paid_at' => 'date',
        'amount' => 'decimal:2',
    ];

    public function subscription(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function account(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}