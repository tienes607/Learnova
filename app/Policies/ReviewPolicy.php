<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('reviews.manage');
    }

    public function view(User $user, Review $review): bool
    {
        return $user->hasPermission('reviews.manage');
    }

    public function delete(User $user, Review $review): bool
    {
        return $user->hasPermission('reviews.manage');
    }
}
