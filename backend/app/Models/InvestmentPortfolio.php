<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvestmentPortfolio extends Model
{
    protected $fillable = ['household_id', 'name', 'risk_profile'];
}
