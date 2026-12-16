<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvestmentPosition extends Model
{
    protected $fillable = ['portfolio_id', 'asset_ref', 'name', 'type', 'quantity', 'avg_cost_per_unit', 'last_operation_at'];
}
