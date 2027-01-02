<?php

namespace App\Modules\Investments\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'symbol', 'name', 'kind', 'quantity', 'acquisition_price',
    'acquisition_date', 'valuation_source', 'current_value_per_unit', 'valuation_date',
])]
class InvestmentPosition extends Model
{
    public const KINDS = ['action', 'etf', 'obligation', 'fonds', 'autre'];
    public const SOURCES = ['manual', 'imported', 'estimated'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity'                => 'decimal:6',
            'acquisition_price'       => 'decimal:4',
            'current_value_per_unit'  => 'decimal:4',
            'acquisition_date'        => 'date:Y-m-d',
            'valuation_date'          => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $position): void {
            $position->id ??= Str::uuid()->toString();
        });
    }
}