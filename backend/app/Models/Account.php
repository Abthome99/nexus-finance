<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    protected $keyType = 'string';
    protected $fillable = ['household_id', 'name', 'type', 'currency', 'initial_balance', 'is_common', 'chart_account_id'];

    /** Type de compte du plan comptable correspondant (actif ou passif). */
    public function accountingType(): string
    {
        return in_array($this->type, ['cash', 'bank', 'savings', 'investment']) ? 'asset' : 'liability';
    }
}
