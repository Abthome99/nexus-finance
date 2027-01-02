<?php

namespace App\Modules\Savings\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'name', 'target_amount', 'target_date', 'status', 'notes'])]
class SavingsGoal extends Model
{
    public const STATUSES = ['active', 'done', 'paused'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:4',
            'target_date'   => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $goal): void {
            $goal->id ??= Str::uuid()->toString();
        });
    }

    /** @return HasMany<SavingsContribution, $this> */
    public function contributions(): HasMany
    {
        return $this->hasMany(SavingsContribution::class);
    }
}