<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanAmortizationSchedule extends Model
{
    protected $fillable = ['liability_id', 'period', 'principal_paid', 'interest_paid', 'remaining_balance'];
}
