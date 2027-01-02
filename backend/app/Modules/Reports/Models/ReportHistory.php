<?php

namespace App\Modules\Reports\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'user_id', 'title', 'kind', 'period_from', 'period_to', 'format', 'filters',
])]
class ReportHistory extends Model
{
    use SoftDeletes;

    public const KINDS = ['monthly', 'yearly', 'category', 'income', 'accounts'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_from' => 'date:Y-m-d',
            'period_to'   => 'date:Y-m-d',
            'filters'     => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $history): void {
            $history->id ??= Str::uuid()->toString();
        });
    }
}