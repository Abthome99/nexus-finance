<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationRun extends Model
{
    public const STATUSES = ['triggered', 'skipped', 'failed'];

    protected $fillable = ['rule_id', 'household_id', 'status', 'context', 'run_at'];

    protected $casts = [
        'context' => 'array',
        'run_at' => 'datetime',
    ];
}
