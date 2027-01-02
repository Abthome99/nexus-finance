<?php

namespace App\Modules\Automation\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['automation_rule_id', 'run_date', 'status', 'details'])]
class AutomationRun extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $run): void {
            $run->id ??= Str::uuid()->toString();
        });
    }
}