<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $keyType = 'string';

    protected $fillable = ['household_id', 'name', 'icon', 'color', 'parent_id', 'is_system'];

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }
}
