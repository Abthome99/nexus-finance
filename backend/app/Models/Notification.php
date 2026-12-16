<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = ['household_id', 'user_id', 'type', 'title', 'body', 'read_at'];
}
