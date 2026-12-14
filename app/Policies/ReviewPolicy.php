<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReviewPolicy
{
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
