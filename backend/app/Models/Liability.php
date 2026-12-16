<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Liability extends Model
{
    protected $keyType = 'string';
    protected $fillable = ['household_id', 'name', 'kind', 'total_amount', 'interest_rate', 'due_date', 'account_id'];
}
