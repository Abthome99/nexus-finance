<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Loan extends Model
{
    public const TYPES = ['pret_immobilier', 'credit_auto', 'credit_conso', 'autre'];

    protected $fillable = [
        'household_id', 'name', 'lender', 'type', 'principal',
        'interest_rate', 'duration_months', 'start_date',
        'monthly_payment', 'insurance_monthly', 'status', 'notes',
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
}
