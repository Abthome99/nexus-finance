<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvestmentDividend extends Model
{
    protected $fillable = ['position_id', 'payment_date', 'amount', 'source'];
}
