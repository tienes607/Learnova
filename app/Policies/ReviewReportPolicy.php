<?php

namespace App\Policies;

use App\Models\ReviewReport;
use App\Models\User;

class ReviewReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('reviews.manage');
    }

    public function view(User $user, ReviewReport $reviewReport): bool
    {
        return $user->hasPermission('reviews.manage');
    }

    public function update(User $user, ReviewReport $reviewReport): bool
    {
        return $user->hasPermission('reviews.manage');
    }
}
