<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    public const TYPES = ['personal', 'family', 'professional', 'real_estate', 'travel', 'purchase', 'savings'];
    public const STATUSES = ['planned', 'in_progress', 'done', 'archived', 'cancelled'];
    public const PRIORITIES = ['low', 'normal', 'high'];

    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $m): void {
            $m->id ??= \Illuminate\Support\Str::uuid()->toString();
        });
    }

    protected $fillable = [
        'household_id', 'name', 'notes', 'type', 'status', 'priority',
        'start_date', 'end_date', 'budget_total', 'color',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'budget_total' => 'decimal:4',
    ];

    public function tasks()
    {
        return $this->hasMany(ProjectTask::class, 'project_id')->orderBy('sort_order');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'project_id');
    }
}