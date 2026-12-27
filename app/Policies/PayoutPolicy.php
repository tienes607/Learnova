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
        return ! $user->trashed() && $user->hasPermission('payouts.manage');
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
            && $user->id === $payout->handlerId();
    }

    public function takeOver(User $user, Payout $payout): bool
    {
        if (! $this->viewAny($user) || $payout->environment !== $this->summary->environment()
            || ! $payout->isOpen() || $user->id === $payout->handlerId()) {
            return false;
        }

        $handler = $payout->assigned_admin_id ? $payout->assignedAdmin : $payout->creator;

        return ! $handler || $handler->trashed() || ! $handler->hasPermission('payouts.manage');
    }

    public function cancel(User $user, Payout $payout): bool
    {
        return $this->viewAny($user) && $payout->environment === $this->summary->environment()
            && $payout->paysDemoWallet();
    }
}
