<?php

namespace App\Modules\Automation\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'name', 'trigger', 'params', 'action', 'active', 'cooldown_minutes'])]
class AutomationRule extends Model
{
    public const TRIGGERS = ['balance_below', 'balance_above', 'budget_percent_exceeded', 'due_date_within_days'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'params' => 'array',
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $rule): void {
            $rule->id ??= Str::uuid()->toString();
        });
    }
}