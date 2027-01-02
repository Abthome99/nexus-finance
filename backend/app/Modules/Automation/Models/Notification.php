<?php

namespace App\Modules\Automation\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'title', 'message', 'level', 'read'])]
class Notification extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $notification): void {
            $notification->id ??= Str::uuid()->toString();
        });
    }
}