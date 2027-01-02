<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'project_id', 'category', 'planned'])]
class ProjectBudgetLine extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'planned' => 'decimal:4', // décimal strict (règle 2) — jamais flottant
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            $line->id ??= Str::uuid()->toString();
        });
    }
}
