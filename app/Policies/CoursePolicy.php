<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;
use Illuminate\Auth\Access\Response;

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

    public function purchase(User $user, Course $course): bool
    {
        return $course->isPubliclyAvailable()
            && $course->instructor_id !== $user->getKey()
            && ! $user->trashed()
            && $user->hasPermission('orders.pay-own');
    }

    public function enrollFree(User $user, Course $course): bool
    {
        return $course->isPubliclyAvailable()
            && $course->isFree()
            && $course->instructor_id !== $user->getKey()
            && $user->isActive()
            && ! $user->trashed()
            && $user->hasPermission('orders.pay-own');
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

    public function viewAnyAsInstructor(User $user): bool
    {
        return $this->isActiveInstructor($user);
    }

    public function createAsInstructor(User $user): bool
    {
        return $this->isActiveInstructor($user);
    }

    public function viewThumbnail(User $user, Course $course): Response
    {
        if (! $this->isActiveInstructor($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function viewRatingsAsInstructor(User $user, Course $course): Response
    {
        if (! $this->isActiveInstructor($user)) {
            return Response::deny('Tài khoản không có quyền xem đánh giá khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function updateAsInstructor(User $user, Course $course): Response
    {
        if (! $this->isActiveInstructor($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        if ($course->blocked_at !== null) {
            return Response::deny('Khóa học đang bị khóa.');
        }

        $hasRevisions = array_key_exists('revisions_count', $course->getAttributes())
            ? (int) $course->getAttribute('revisions_count') > 0
            : $course->revisions()->exists();

        if (! $hasRevisions && $course->status === 'draft' && $course->published_revision_id === null) {
            return Response::allow();
        }

        if (in_array($course->latestSubmission?->status, ['approved', 'rejected'], true) && ! $course->hasPendingSubmission()) {
            return Response::allow();
        }

        return Response::deny('Khóa học chưa thể chỉnh sửa trong trạng thái hiện tại.');
    }

    public function viewPublicationAsInstructor(User $user, Course $course): Response
    {
        if (! $this->isActiveInstructor($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function submitForReviewAsInstructor(User $user, Course $course): Response
    {
        if (! $this->isActiveInstructor($user)) {
            return Response::deny('Tài khoản không có quyền quản lý khóa học.');
        }

        if ((string) $course->instructor_id !== (string) $user->id || $course->trashed()) {
            return Response::denyAsNotFound();
        }

        if ($course->blocked_at !== null) {
            return Response::deny('Khóa học đang bị tạm khóa nên không thể gửi xét duyệt.');
        }

        if ($course->submissions()->where('status', 'pending')->exists()) {
            return Response::deny('Khóa học hiện đang có bản gửi chờ quản trị viên xét duyệt.');
        }

        return Response::allow();
    }

    private function isActiveInstructor(User $user): bool
    {
        return $user->role === 'instructor'
            && $user->status === 'active'
            && ! $user->trashed();
    }
}
