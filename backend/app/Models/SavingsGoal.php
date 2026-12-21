<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavingsGoal extends Model
{
    /** Statuts FR du module — « active » (héritage 0005) est normalisé en « open ». */
    public const STATUSES = ['open', 'paused', 'completed', 'cancelled'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** Le PK uuid n'a pas de défaut SQL : il est généré à la création. */
    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->id ??= \Illuminate\Support\Str::uuid()->toString();
        });
    }

    protected $fillable = [
        'household_id', 'name', 'target_amount', 'deadline',
        'account_id', 'currency', 'status', 'notes',
    ];

    protected $casts = [
        'deadline' => 'date',
        'target_amount' => 'decimal:4',
    ];

    public function contributions()
    {
        return $this->hasMany(SavingsContribution::class, 'goal_id');
    }
}
