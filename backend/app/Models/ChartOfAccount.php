<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChartOfAccount extends Model
{
    protected $keyType = 'string';
    protected $fillable = ['code', 'name', 'type', 'parent_id', 'household_id', 'is_system', 'is_active'];
}
