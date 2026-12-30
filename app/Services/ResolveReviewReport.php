<?php

namespace App\Services;

use App\Models\ReviewReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ResolveReviewReport
{
    public function handle(ReviewReport $report, User $actor, string $resolution, bool $removeReview): bool
    {
        Gate::forUser($actor)->authorize('update', $report);

        return DB::transaction(function () use ($report, $actor, $resolution, $removeReview): bool {
            // Lock the review before its reports, in the same order as direct removal.
            $review = $report->review()->lockForUpdate()->firstOrFail();
            $pending = $review->reports()->whereKey($report->getKey())
                ->where('status', 'pending')->lockForUpdate()->first();

            if ($pending === null || $review->trashed()) {
                return false;
            }

            $pending->close($actor, $removeReview ? 'resolved' : 'dismissed', $resolution, now());
            if ($removeReview) {
                $review->removeForViolation($actor, $resolution);
            }

            return true;
        }, attempts: 3);
    }
}
