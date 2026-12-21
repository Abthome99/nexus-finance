<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavingsContribution extends Model
{
    protected $fillable = [
        'household_id', 'goal_id', 'date', 'amount',
        'description', 'source_type', 'transaction_id', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:4',
    ];

    public function goal()
    {
        return $this->belongsTo(SavingsGoal::class, 'goal_id');
    }
}
