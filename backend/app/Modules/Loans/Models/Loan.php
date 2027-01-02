<?php

namespace App\Modules\Loans\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'name', 'type', 'capital_initial', 'interest_rate',
    'duration_months', 'insurance_monthly', 'start_date', 'due_day', 'status',
])]
class Loan extends Model
{
    public const TYPES = ['pret_immobilier', 'credit_auto', 'credit_conso', 'autre'];
    public const STATUSES = ['active', 'closed'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capital_initial'   => 'decimal:4',
            'interest_rate'     => 'decimal:6',
            'insurance_monthly' => 'decimal:4',
            'start_date'        => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $loan): void {
            $loan->id ??= Str::uuid()->toString();
            // Défaut « active » dès la création (leçon du projet : statut NULL = charge jamais créée).
            $loan->status ??= self::STATUSES[0];
        });
    }
}