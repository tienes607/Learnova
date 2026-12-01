<?php

namespace App\Services;

use App\Models\ReviewReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ResolveReviewReport
{
    public function handle(ReviewReport $report, User $actor, string $resolution, bool $removeReview): bool
    {
        abort_unless($actor->role === 'admin' && $actor->isActive(), 403);

        return DB::transaction(function () use ($report, $actor, $resolution, $removeReview): bool {
            $now = now();
            $updated = ReviewReport::whereKey($report->getKey())->where('status', 'pending')->update([
                'status' => $removeReview ? 'resolved' : 'dismissed',
                'resolved_by' => $actor->getKey(),
                'resolved_at' => $now,
                'resolution' => trim($resolution),
            ]);

            if ($updated && $removeReview) {
                $report->review()->withoutTrashed()->update(['status' => 'deleted', 'deleted_at' => $now]);
            }

            return $updated === 1;
        });
    }
}
