<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Liability extends Model
{
    public const TYPES = ['pret_immobilier', 'credit_auto', 'credit_conso', 'dette_diverse'];

    protected $fillable = [
        'household_id', 'name', 'type', 'principal_amount',
        'interest_rate', 'duration_months', 'remaining_balance',
        'start_date', 'notes',
    ];

    protected $casts = [
        'principal_amount' => 'decimal:4',
        'interest_rate' => 'decimal:3',
        'remaining_balance' => 'decimal:4',
        'duration_months' => 'integer',
        'start_date' => 'date',
    ];

    public function household(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** Solde restant effectif : surcharge manuelle si saisie, sinon capital initial. */
    public function effectiveBalance(): float
    {
        return (float) ($this->remaining_balance ?? $this->principal_amount ?? 0);
    }
}
