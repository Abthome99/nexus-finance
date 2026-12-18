<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historique daté du cours / valorisation d'une position (source tracée). */
class InvestmentValuation extends Model
{
    protected $fillable = ['household_id', 'position_id', 'valued_at', 'price_per_unit', 'source', 'note'];

    protected $casts = [
        'valued_at' => 'date',
        'price_per_unit' => 'decimal:4',
    ];

    public function position(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(InvestmentPosition::class, 'position_id');
    }
}
