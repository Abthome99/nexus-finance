<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'project_id', 'parent_task_id', 'title', 'description', 'status',
    'priority', 'assignee_user_id', 'due_date', 'start_date', 'is_milestone', 'completed_at', 'position',
])]
class ProjectTask extends Model
{
    public const STATUSES = ['a_faire', 'en_cours', 'fait'];
    public const PRIORITIES = ['faible', 'normale', 'haute', 'urgente'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'due_date'      => 'date:Y-m-d',
            'start_date'    => 'date:Y-m-d',
            'completed_at'  => 'datetime',
            'is_milestone'  => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $task): void {
            $task->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<ProjectTask, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_task_id');
    }

    /** @return HasMany<ProjectTask, $this> */
    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_task_id');
    }

    /** @return HasMany<ProjectTaskComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(ProjectTaskComment::class);
    }
}
