<?php

namespace App\Modules\Savings\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['savings_goal_id', 'account_id', 'amount', 'type', 'contribution_date', 'label'])]
class SavingsContribution extends Model
{
    public const TYPES = ['deposit', 'withdrawal'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount'             => 'decimal:4',
            'contribution_date'  => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $contribution): void {
            $contribution->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<SavingsGoal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class, 'savings_goal_id');
    }
}