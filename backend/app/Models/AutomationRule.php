<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationRule extends Model
{
    /** Types de déclencheurs supportés (skeleton 0008 + service). */
    public const TRIGGERS = ['balance_below', 'balance_above', 'budget_percent_exceeded', 'due_date_within_days'];

    protected $fillable = ['household_id', 'name', 'trigger', 'actions', 'is_active', 'last_run_at', 'cooldown_minutes'];

    protected $casts = [
        'trigger' => 'array',
        'actions' => 'array',
        'is_active' => 'boolean',
        'last_run_at' => 'datetime',
    ];
}
