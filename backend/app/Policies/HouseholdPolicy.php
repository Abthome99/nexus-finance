<?php

namespace App\Policies;

use App\Models\Household;
use App\Models\User;

class HouseholdPolicy
{
    public function view(User $user, Household $household): bool
    {
        return $this->hasMember($user, $household);
    }

    public function update(User $user, Household $household): bool
    {
        return $this->roleIn($user, $household, ['owner', 'admin']);
    }

    public function manageMembers(User $user, Household $household): bool
    {
        return $this->roleIn($user, $household, ['owner', 'admin']);
    }

    private function hasMember(User $user, Household $household): bool
    {
        return $household->members()->where('user_id', $user->id)->exists();
    }

    private function roleIn(User $user, Household $household, array $roles): bool
    {
        return $household->members()
            ->where('user_id', $user->id)
            ->whereIn('role', $roles)
            ->exists();
    }
}
