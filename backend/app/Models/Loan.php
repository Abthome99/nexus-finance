<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Loan extends Model
{
    /** Un crédit créé sans statut explicite est actif par défaut (génère sa charge fixe). */
    protected $attributes = [
        'status' => 'active',
    ];
    public const TYPES = ['pret_immobilier', 'credit_auto', 'credit_conso', 'autre'];

    protected $fillable = [
        'household_id', 'name', 'lender', 'type', 'principal',
        'interest_rate', 'duration_months', 'start_date',
        'monthly_payment', 'insurance_monthly', 'due_day', 'status', 'notes', 'subscription_id',
    ];

    protected $casts = [
        'principal' => 'decimal:4',
        'interest_rate' => 'decimal:3',
        'duration_months' => 'integer',
        'start_date' => 'date',
        'monthly_payment' => 'decimal:4',
        'insurance_monthly' => 'decimal:4',
    ];

    public function household(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** Charge récurrente générée depuis ce prêt (null tant que non synchronisée). */
    public function subscription(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }
}
