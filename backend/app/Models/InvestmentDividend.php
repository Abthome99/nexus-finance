<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvestmentDividend extends Model
{
    protected $fillable = ['household_id', 'position_id', 'paid_at', 'amount_total', 'source', 'note'];

    protected $casts = [
        'paid_at' => 'date',
        'amount_total' => 'decimal:4',
    ];

    public function position(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(InvestmentPosition::class, 'position_id');
    }
}
