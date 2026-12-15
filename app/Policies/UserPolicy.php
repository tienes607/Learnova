<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function view(User $user, User $model): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasPermission('users.manage');
    }

    public function changeRole(User $user, User $model): bool
    {
        return $this->update($user, $model) && $user->hasPermission('users.change-role');
    }

    public function delete(User $user, User $model): bool
    {
        return $user->hasPermission('users.manage') && $user->id !== $model->id;
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission('users.manage');
    }
}
