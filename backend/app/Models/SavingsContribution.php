<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavingsContribution extends Model
{
    protected $fillable = ['goal_id', 'date', 'amount', 'source_type'];
}
