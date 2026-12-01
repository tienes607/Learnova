<?php

namespace App\Policies;

use App\Models\RevenuePolicy;
use App\Models\User;

class RevenuePolicyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin' && $user->status === 'active';
    }

    public function view(User $user, RevenuePolicy $policy): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, RevenuePolicy $policy): bool
    {
        return false;
    }

    public function delete(User $user, RevenuePolicy $policy): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
