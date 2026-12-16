<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavingsGoal extends Model
{
    protected $keyType = 'string';
    protected $fillable = ['household_id', 'name', 'target_amount', 'deadline', 'account_id', 'status'];
}
