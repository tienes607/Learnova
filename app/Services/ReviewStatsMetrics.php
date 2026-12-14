<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Review;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class ReviewStatsMetrics
{
    public const FIVE_STAR_RATINGS = [5];

    public const LOW_RATINGS = [1, 2];

    /**
     * @return array{total_reviews: int, average_rating: float}
     */
    public function summary(?Carbon $start = null, ?Carbon $end = null, int|string|null $categoryId = null): array
    {
        return Arr::only($this->report($start, $end, $categoryId), ['total_reviews', 'average_rating']);
    }

    /**
     * @return array{total_reviews: int, average_rating: float, rating_counts: array<int, int>}
     */
    public function report(?Carbon $start = null, ?Carbon $end = null, int|string|null $categoryId = null): array
    {
        $countsByRating = $this->filteredReviews($start, $end, $categoryId)
            ->selectRaw('rating, COUNT(*) as review_count')
            ->groupBy('rating')
            ->pluck('review_count', 'rating');

        $ratingCounts = [];
        $ratingSum = 0;

        foreach (range(5, 1) as $rating) {
            $reviewCount = (int) ($countsByRating[$rating] ?? 0);
            $ratingCounts[$rating] = $reviewCount;
            $ratingSum += $rating * $reviewCount;
        }

        $totalReviews = array_sum($ratingCounts);

        return [
            'total_reviews' => $totalReviews,
            'average_rating' => $totalReviews > 0 ? round($ratingSum / $totalReviews, 1) : 0.0,
            'rating_counts' => $ratingCounts,
        ];
    }

    public function firstReviewDate(int|string|null $categoryId): ?string
    {
        return $this->filteredReviews(null, null, $categoryId)->min('reviews.created_at');
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    public function trend(Carbon $start, Carbon $end, int|string|null $categoryId = null): array
    {
        if ($start->gt($end)) {
            return [];
        }

        $days = $start->diffInDays($end);
        [$period, $expression, $keyFormat, $labelFormat] = match (true) {
            $days >= 1095 => ['year', 'YEAR(created_at)', 'Y', 'Y'],
            $days >= 180 => ['month', "DATE_FORMAT(created_at, '%Y-%m')", 'Y-m', 'm/Y'],
            $days >= 45 => ['week', 'YEARWEEK(created_at, 3)', 'oW', 'd/m/Y'],
            default => ['day', 'DATE(created_at)', 'Y-m-d', 'd/m'],
        };

        $counts = $this->filteredReviews($start, $end, $categoryId)
            ->selectRaw("{$expression} as period, COUNT(*) as review_count")
            ->groupBy('period')
            ->pluck('review_count', 'period');

        if ($counts->isEmpty()) {
            return [];
        }

        $current = $period === 'week'
            ? $start->copy()->startOfWeek(Carbon::MONDAY)
            : $start->copy()->startOf($period);
        $series = [];

        while ($current->lte($end)) {
            $series[] = [
                'label' => $current->max($start)->format($labelFormat),
                'count' => (int) ($counts[$current->format($keyFormat)] ?? 0),
            ];
            $current->add($period, 1);
        }

        return $series;
    }

    /**
     * @return Builder<Course>
     */
    public function fiveStarCourses(?Carbon $start = null, ?Carbon $end = null, int|string|null $categoryId = null): Builder
    {
        $reviews = $this->reviewsWithRatings(Review::query(), self::FIVE_STAR_RATINGS, $start, $end, $categoryId);

        return $this->coursesWithReviewCounts($reviews, 'five_star_count');
    }

    /**
     * @return Builder<Course>
     */
    public function lowRatedCourses(?Carbon $start = null, ?Carbon $end = null, int|string|null $categoryId = null): Builder
    {
        $reviews = $this->reviewsWithRatings(Review::query(), self::LOW_RATINGS, $start, $end, $categoryId);

        return $this->coursesWithReviewCounts($reviews, 'low_rating_count');
    }

    /**
     * @param  Builder<Review>  $reviews
     * @return Builder<Course>
     */
    private function coursesWithReviewCounts(Builder $reviews, string $countAlias): Builder
    {
        $counts = $reviews
            ->join('enrollments', 'enrollments.id', '=', 'reviews.enrollment_id')
            ->selectRaw('enrollments.course_id, COUNT(*) as review_count')
            ->groupBy('enrollments.course_id');

        return Course::withTrashed()
            ->joinSub($counts, 'rating_counts', 'rating_counts.course_id', '=', 'courses.id')
            ->select('courses.*', "rating_counts.review_count as {$countAlias}");
    }

    /**
     * @param  Builder<Review>  $query
     * @param  list<int>  $ratings
     * @return Builder<Review>
     */
    public function reviewsForCourse(Builder $query, int|string $courseId, array $ratings, ?Carbon $start, ?Carbon $end, int|string|null $categoryId): Builder
    {
        return $this->reviewsWithRatings($query, $ratings, $start, $end, $categoryId)
            ->whereHas('enrollment', fn (Builder $enrollment): Builder => $enrollment->where('course_id', $courseId));
    }

    /**
     * @return Builder<Review>
     */
    private function filteredReviews(?Carbon $start, ?Carbon $end, int|string|null $categoryId): Builder
    {
        return $this->applyFilters(Review::query(), $start, $end, $categoryId);
    }

    /**
     * @param  Builder<Review>  $query
     * @param  list<int>  $ratings
     * @return Builder<Review>
     */
    private function reviewsWithRatings(Builder $query, array $ratings, ?Carbon $start, ?Carbon $end, int|string|null $categoryId): Builder
    {
        return $this->applyFilters($query, $start, $end, $categoryId)
            ->withoutTrashed()
            ->whereIn('reviews.rating', $ratings);
    }

    /**
     * @param  Builder<Review>  $query
     * @return Builder<Review>
     */
    private function applyFilters(Builder $query, ?Carbon $start, ?Carbon $end, int|string|null $categoryId): Builder
    {
        return $query
            ->when($start, fn (Builder $query): Builder => $query->where('reviews.created_at', '>=', $start->format('Y-m-d H:i:s.u')))
            ->when($end, fn (Builder $query): Builder => $query->where('reviews.created_at', '<=', $end->format('Y-m-d H:i:s.u')))
            ->when(filled($categoryId), fn (Builder $query): Builder => $query->whereHas(
                'enrollment.course',
                fn (Builder $courseQuery): Builder => $courseQuery->where('category_id', $categoryId),
            ));
    }
}
