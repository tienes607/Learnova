<?php

namespace App\Services;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class InstructorQualityReportMetrics
{
    /**
     * @return Builder<User>
     */
    public function getInstructorQualityQuery(): Builder
    {
        $publishedReviewMetrics = Review::query()
            ->published()
            ->join('enrollments', 'reviews.enrollment_id', '=', 'enrollments.id')
            ->join('courses', 'enrollments.course_id', '=', 'courses.id')
            ->select('courses.instructor_id')
            ->selectRaw('COUNT(reviews.id) as review_count')
            ->selectRaw('AVG(reviews.rating) as average_rating')
            ->groupBy('courses.instructor_id');

        return User::query()
            ->where('users.role', 'instructor')
            ->leftJoinSub(
                $publishedReviewMetrics,
                'instructor_quality_metrics',
                function (JoinClause $join): void {
                    $join->on('users.id', '=', 'instructor_quality_metrics.instructor_id');
                },
            )
            ->select([
                'users.id',
                'users.name',
                'instructor_quality_metrics.average_rating',
            ])
            ->selectRaw('COALESCE(instructor_quality_metrics.review_count, 0) as review_count');
    }
}
