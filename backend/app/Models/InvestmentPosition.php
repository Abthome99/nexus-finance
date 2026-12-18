<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvestmentPosition extends Model
{
    public const KINDS = ['action', 'etf', 'obligation', 'fonds', 'autre'];
    public const SOURCES = ['manuelle', 'estimation'];

    protected $fillable = [
        'household_id', 'name', 'kind', 'ticker', 'currency',
        'quantity', 'acquisition_price', 'acquisition_date',
        'current_price', 'current_price_source', 'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:6',
        'acquisition_price' => 'decimal:4',
        'current_price' => 'decimal:4',
        'acquisition_date' => 'date',
    ];

    public function household(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function valuations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InvestmentValuation::class)->latest('valued_at');
    }

    public function dividends(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InvestmentDividend::class);
    }
}
