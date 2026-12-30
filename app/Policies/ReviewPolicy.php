<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentGrant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;

class ReviewPolicy
{
    public function create(User $user, Course $course): bool
    {
        if (! $user->isActive() || $user->trashed() || ! $course->isPubliclyAvailable()) {
            return false;
        }

        return Enrollment::query()
            ->where('user_id', $user->getKey())
            ->where('course_id', $course->getKey())
            ->whereNotNull('started_at')
            ->whereHas('grant', fn (Builder $grant): Builder => $grant
                ->whereIn('source', ['free', 'paid'])
                ->whereNull('revoked_at'))
            ->whereDoesntHave('review', fn (Builder $review): Builder => $review->withTrashed())
            ->exists();
    }

    public function updateOwn(User $user, Review $review): bool
    {
        if (! $user->isActive() || $user->trashed() || $review->trashed()
            || $review->enrollment->started_at === null
            || $review->enrollment->user_id !== $user->getKey()
            || ! $review->enrollment->course?->isPubliclyAvailable()) {
            return false;
        }

        return EnrollmentGrant::query()
            ->where('enrollment_id', $review->enrollment_id)
            ->whereIn('source', ['free', 'paid'])
            ->whereNull('revoked_at')
            ->exists();
    }

    public function report(User $user, Review $review): Response
    {
        if (! $user->isActive() || $user->trashed()) {
            return Response::deny();
        }

        return $review->status === 'published' && ! $review->trashed()
            && $review->enrollment->course?->isPubliclyAvailable()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('reviews.manage');
    }

    public function view(User $user, Review $review): bool
    {
        return $user->hasPermission('reviews.manage');
    }

    public function deleteOwn(User $user, Review $review): bool
    {
        return $user->isActive() && ! $user->trashed()
            && $review->enrollment->user_id === $user->getKey();
    }

    public function delete(User $user, Review $review): bool
    {
        return $user->hasPermission('reviews.manage');
    }
}
