<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CoursePolicy
{
    public function create(User $user): bool
    {
        return $user->role === 'instructor'
            && $user->status === 'active'
            && ! $user->trashed();
    }

    public function update(User $user, Course $course): Response
    {
        if (! $this->create($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        if ($course->status !== 'draft'
            || $course->blocked_at !== null
            || $course->published_revision_id !== null
            || $course->revisions()->exists()) {
            return Response::deny('Khóa học nằm ngoài phạm vi sửa của Course Basic hiện tại.');
        }

        return Response::allow();
    }
}
