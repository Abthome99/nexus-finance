<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Simulation extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        // PK uuid sans défaut SQL : généré à la création (comme SavingsGoal).
        static::creating(function (self $m): void {
            $m->id ??= \Illuminate\Support\Str::uuid()->toString();
        });
    }

    protected $fillable = ['household_id', 'name', 'params', 'notes'];

    protected $casts = [
        'params' => 'array',
    ];
}