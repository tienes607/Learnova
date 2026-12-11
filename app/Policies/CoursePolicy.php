<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function view(User $user, Course $course): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Course $course): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function delete(User $user, Course $course): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function approve(User $user, Course $course): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function reject(User $user, Course $course): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function publish(User $user, Course $course): bool
    {
        return $user->hasPermission('courses.manage');
    }

    public function unpublish(User $user, Course $course): bool
    {
        return $user->hasPermission('courses.manage');
    }
}
