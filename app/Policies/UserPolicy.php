<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function view(User $user, User $model): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function update(User $user, User $model): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function delete(User $user, User $model): bool
    {
        return $this->isActiveAdmin($user) && $user->id !== $model->id;
    }

    public function deleteAny(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    protected function isActiveAdmin(User $user): bool
    {
        return $user->role === 'admin' && $user->status === 'active';
    }
}
