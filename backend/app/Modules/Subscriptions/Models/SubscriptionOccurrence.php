<?php

namespace App\Modules\Subscriptions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['subscription_id', 'due_date', 'amount', 'status', 'transaction_id'])]
class SubscriptionOccurrence extends Model
{
    public const STATUSES = ['planned', 'overdue', 'paid', 'skipped'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'amount'   => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $occurrence): void {
            $occurrence->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}