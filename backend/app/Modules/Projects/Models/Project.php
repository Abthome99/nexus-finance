<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'name', 'description', 'status', 'priority', 'kind', 'category',
    'tags', 'color', 'icon', 'start_date', 'end_date', 'budget_total',
])]
class Project extends Model
{
    public const STATUSES = ['planifie', 'en_cours', 'pause', 'termine', 'archive'];
    public const PRIORITIES = ['faible', 'normale', 'haute', 'urgente'];
    public const KINDS = ['personnel', 'familial', 'professionnel', 'immobilier', 'voyage', 'achat', 'epargne'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tags'         => 'array',
            'start_date'   => 'date:Y-m-d',
            'end_date'     => 'date:Y-m-d',
            'budget_total' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $project): void {
            $project->id ??= Str::uuid()->toString();
        });
    }

    /** @return HasMany<ProjectTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class);
    }

    /** @return BelongsTo<\App\Modules\Workspaces\Models\Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Workspaces\Models\Household::class);
    }

    /** @return HasMany<ProjectBudgetLine, $this> */
    public function budgetLines(): HasMany
    {
        return $this->hasMany(ProjectBudgetLine::class);
    }

    /** @return HasMany<ProjectFinancing, $this> */
    public function financings(): HasMany
    {
        return $this->hasMany(ProjectFinancing::class);
    }
}
