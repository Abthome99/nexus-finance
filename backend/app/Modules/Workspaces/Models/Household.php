<?php

namespace App\Modules\Workspaces\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'description'])]
class Household extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $household): void {
            $household->id ??= Str::uuid()->toString();
        });
    }

    /** @return HasMany<HouseholdMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(HouseholdMember::class);
    }

    /** @return HasMany<\App\Modules\Accounting\Models\Journal, $this> */
    public function journals(): HasMany
    {
        return $this->hasMany(\App\Modules\Accounting\Models\Journal::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'household_members', 'household_id', 'user_id')
            ->withPivot('role')->withTimestamps();
    }
}