<?php

namespace App\Services;

use App\Models\FinancialAdjustment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class InstructorRevenueSummary
{
    /**
     * @return array{earned: float, paid: float, available: float, pending_payout: float, payouts_blocked: bool}
     */
    public function calculate(User $instructor): array
    {
        $instructorId = $instructor->getKey();
        $now = now();

        $allocations = RevenueAllocation::query()
            ->where('instructor_id', $instructorId);

        $adjustments = FinancialAdjustment::query()
            ->where('effective_at', '<=', $now)
            ->whereHas('allocation', fn (Builder $query): Builder => $query->where('instructor_id', $instructorId));

        $eligibleAllocations = (clone $allocations)
            ->where('eligible_at', '<=', $now);

        $eligibleAdjustments = (clone $adjustments)
            ->whereHas('allocation', fn (Builder $query): Builder => $query->where('eligible_at', '<=', $now));

        $payouts = Payout::query()
            ->where('instructor_id', $instructorId);

        $earned = (float) (clone $allocations)->sum('instructor_amount')
            + (float) (clone $adjustments)->sum('instructor_delta');
        $eligible = (float) $eligibleAllocations->sum('instructor_amount')
            + (float) $eligibleAdjustments->sum('instructor_delta');
        $paid = (float) (clone $payouts)
            ->where('status', 'succeeded')
            ->sum('amount');
        $pendingPayout = (float) (clone $payouts)
            ->whereIn('status', ['requested', 'processing', 'unknown'])
            ->sum('amount');

        return [
            'earned' => $earned,
            'paid' => $paid,
            'available' => $eligible - $paid - $pendingPayout,
            'pending_payout' => $pendingPayout,
            'payouts_blocked' => (bool) $instructor->payouts_blocked,
        ];
    }
}
