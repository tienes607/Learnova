<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class EnrollmentPolicy
{
    public function manageAccess(User $user, Enrollment $enrollment): bool
    {
        return ! $user->trashed() && $user->hasPermission('users.manage') && $user->hasPermission('reports.view');
    }

    /**
     * Authorize learner access to a published (or previously published and unpublished) course.
     *
     * Entitlement is strictly determined by an active, non-revoked EnrollmentGrant (OD-11),
     * independent of the user's current role.
     */
    public function learn(User $user, Course $course): Response
    {
        if ($user->status !== 'active' || $user->trashed()) {
            return Response::deny('Tài khoản của bạn không ở trạng thái hoạt động.');
        }

        if ($course->trashed() || $course->published_revision_id === null) {
            return Response::denyAsNotFound();
        }

        if ($course->blocked_at !== null) {
            return Response::deny('Khóa học này hiện đang bị tạm khóa và không thể truy cập.');
        }

        $enrollment = Enrollment::query()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->with('grant:id,enrollment_id,revoked_at')
            ->first(['id', 'user_id', 'course_id']);

        if ($enrollment === null || $enrollment->grant === null) {
            return Response::deny('Bạn chưa có quyền học khóa học này.');
        }

        if ($enrollment->grant->revoked_at !== null) {
            return Response::deny('Quyền học của bạn cho khóa học này hiện đã bị thu hồi.');
        }

        return Response::allow();
    }
}
