<?php

namespace App\Models;

class AutomationRule extends Model
{
    protected $fillable = ['household_id', 'name', 'trigger', 'actions', 'is_active', 'last_run_at'];

    protected $casts = ['trigger' => 'array', 'actions' => 'array'];
}
