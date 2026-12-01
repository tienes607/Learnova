<?php

namespace App\Policies;

use App\Models\Payout;
use App\Models\User;
use App\Services\InstructorRevenueSummary;

class PayoutPolicy
{
    public function __construct(private readonly InstructorRevenueSummary $summary) {}

    public function viewAny(User $user): bool
    {
        return $user->role === 'admin' && $user->isActive();
    }

    public function view(User $user, Payout $payout): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function confirm(User $user, Payout $payout): bool
    {
        return $this->cancel($user, $payout) && $user->id === $payout->created_by;
    }

    public function cancel(User $user, Payout $payout): bool
    {
        return $this->viewAny($user) && $payout->environment === $this->summary->environment();
    }
}
