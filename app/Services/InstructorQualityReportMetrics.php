<?php

namespace App\Services;

use App\Filament\Support\ReportDateRange;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class InstructorQualityReportMetrics
{
    /**
     * @return Builder<User>
     */
    public function getInstructorQualityQuery(?ReportDateRange $period = null): Builder
    {
        $publishedReviewMetrics = $this->publishedCourseReviews($period)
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

    /**
     * @return array{total_reviews: int, rating_counts: array<int, int>}
     */
    public function ratingDistribution(User $instructor, ?ReportDateRange $period = null): array
    {
        $counts = $this->publishedCourseReviews($period)
            ->where('courses.instructor_id', $instructor->getKey())
            ->toBase()
            ->selectRaw('reviews.rating, COUNT(*) as review_count')
            ->groupBy('reviews.rating')
            ->pluck('review_count', 'rating');

        $ratingCounts = [];

        foreach (range(5, 1) as $rating) {
            $ratingCounts[$rating] = (int) $counts->get($rating, 0);
        }

        return ['total_reviews' => array_sum($ratingCounts), 'rating_counts' => $ratingCounts];
    }

    /**
     * @return Builder<Review>
     */
    private function publishedCourseReviews(?ReportDateRange $period): Builder
    {
        $reviews = Review::query()
            ->published()
            ->join('enrollments', 'reviews.enrollment_id', '=', 'enrollments.id')
            ->join('courses', 'enrollments.course_id', '=', 'courses.id');

        return $period?->apply($reviews, 'reviews.created_at') ?? $reviews;
    }
}
