<?php

namespace App\Services;

use App\Models\CourseSubmission;
use App\Models\Payout;
use App\Models\ReviewReport;

class AdminDashboardNavigationMetrics
{
    /**
     * @return array{pendingCourses: int, pendingReports: int, pendingPayouts: int, totalAlerts: int}
     */
    public function getCounts(): array
    {
        $pendingCourseCount = CourseSubmission::query()->where('status', 'pending')->count();
        $pendingReportCount = ReviewReport::query()->where('status', 'pending')->count();
        $pendingPayoutCount = Payout::query()->whereIn('status', ['requested', 'unknown'])->count();

        return [
            'pendingCourses' => $pendingCourseCount,
            'pendingReports' => $pendingReportCount,
            'pendingPayouts' => $pendingPayoutCount,
            'totalAlerts' => $pendingCourseCount + $pendingReportCount + $pendingPayoutCount,
        ];
    }
}
