<?php

namespace App\Models;

class AutomationRun extends Model
{
    protected $fillable = ['rule_id', 'status', 'context', 'run_at'];
}
