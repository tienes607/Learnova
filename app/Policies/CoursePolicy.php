<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function view(User $user, Course $course): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Course $course): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function delete(User $user, Course $course): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function approve(User $user, Course $course): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function reject(User $user, Course $course): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function publish(User $user, Course $course): bool
    {
        return $this->isActiveAdmin($user);
    }

    public function unpublish(User $user, Course $course): bool
    {
        return $this->isActiveAdmin($user);
    }

    protected function isActiveAdmin(User $user): bool
    {
        return $user->role === 'admin' && $user->status === 'active';
    }
}
