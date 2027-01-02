<?php

namespace App\Modules\Subscriptions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'name', 'amount', 'frequency', 'first_charge',
    'due_day', 'account_id', 'category', 'status',
])]
class Subscription extends Model
{
    public const FREQUENCIES = ['monthly', 'yearly', 'weekly'];
    public const STATUSES = ['active', 'closed'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount'       => 'decimal:4',
            'first_charge' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $subscription): void {
            $subscription->id ??= Str::uuid()->toString();
            // Défaut « active » dès la création (leçon du projet : statut NULL = charge jamais créée).
            $subscription->status ??= self::STATUSES[0];
        });
    }

    /** @return HasMany<SubscriptionOccurrence, $this> */
    public function occurrences(): HasMany
    {
        return $this->hasMany(SubscriptionOccurrence::class);
    }

    /** @return BelongsTo<\App\Modules\Workspaces\Models\Household, $this> */
    public function household(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Modules\Workspaces\Models\Household::class);
    }
}