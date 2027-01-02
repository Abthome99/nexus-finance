<?php

namespace App\Modules\Budgets\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'category_id', 'name', 'amount', 'period_start', 'period_end'])]
class Budget extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end'   => 'date:Y-m-d',
            'amount'       => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $budget): void {
            $budget->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<\App\Modules\Categories\Models\Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Categories\Models\Category::class);
    }
}