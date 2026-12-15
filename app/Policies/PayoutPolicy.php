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
        return $user->hasPermission('payouts.manage');
    }

    public function view(User $user, Payout $payout): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function downloadEvidence(User $user, Payout $payout): bool
    {
        return $this->view($user, $payout) || ($user->hasPermission('payouts.view-own')
            && $user->id === $payout->instructor_id && $payout->environment === $this->summary->environment());
    }

    public function confirm(User $user, Payout $payout): bool
    {
        return $this->viewAny($user) && $payout->environment === $this->summary->environment()
            && $user->id === $payout->created_by;
    }

    public function cancel(User $user, Payout $payout): bool
    {
        return $this->viewAny($user) && $payout->environment === $this->summary->environment()
            && $payout->paysDemoWallet();
    }
}
