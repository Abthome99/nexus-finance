<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    protected $keyType = 'string';
    protected $fillable = ['household_id', 'name', 'kind', 'acquisition_value', 'acquired_at', 'current_value', 'notes'];
}
