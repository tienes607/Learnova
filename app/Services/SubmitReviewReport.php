<?php

namespace App\Services;

use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SubmitReviewReport
{
    public function handle(Review $review, User $reporter, string $reason): ReviewReport
    {
        return DB::transaction(function () use ($review, $reporter, $reason): ReviewReport {
            $reporter = User::query()->sharedLock()->findOrFail($reporter->getKey());
            $review = Review::query()
                ->with(['enrollment.course' => fn (BelongsTo $course): Builder => $course->getQuery()->sharedLock()])
                ->sharedLock()->findOrFail($review->getKey());
            Gate::forUser($reporter)->authorize('report', $review);

            $report = $review->reports()->make(['reason' => trim($reason)]);
            $report->reporter()->associate($reporter);
            $report->status = 'pending';
            $report->saveOrFail();
            $report->recordStatusChange();

            return $report;
        }, attempts: 3);
    }
}
