<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Utilisateur NEXUS Finance.
 */
class User extends Authenticatable
{
    protected $keyType = 'string';

    use HasApiTokens, HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'password', 'timezone', 'locale', 'theme',
    ];

    protected $hidden = ['password', 'remember_token'];

    public function households()
    {
        return $this->hasMany(Household::class, 'owner_id');
    }

    public function memberships()
    {
        return $this->hasMany(WorkspaceMember::class);
    }
}
