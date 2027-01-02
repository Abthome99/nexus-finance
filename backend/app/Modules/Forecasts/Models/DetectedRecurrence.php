<?php

namespace App\Modules\Forecasts\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'user_id', 'signature', 'kind', 'category', 'description', 'amount',
    'frequency', 'interval_days', 'account_id', 'source', 'status',
    'next_expected_date', 'occurrences_count', 'confidence', 'notes',
])]
class DetectedRecurrence extends Model
{
    use SoftDeletes;

    public const KINDS = ['revenu', 'depense', 'abonnement', 'credit', 'paiement'];
    public const FREQUENCIES = ['monthly', 'quarterly', 'yearly', 'weekly', 'irregular'];
    public const STATUSES = ['detected', 'confirmed', 'ignored'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount'              => 'decimal:4',
            'confidence'          => 'decimal:2',
            'next_expected_date'  => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $recurrence): void {
            $recurrence->id ??= Str::uuid()->toString();
        });
    }
}