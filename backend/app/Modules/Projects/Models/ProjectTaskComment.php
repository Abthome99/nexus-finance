<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['project_task_id', 'user_id', 'body'])]
class ProjectTaskComment extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [];
    }

    protected static function booted(): void
    {
        static::creating(function (self $comment): void {
            $comment->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<ProjectTask, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    /** @return BelongsTo<\App\Models\User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
