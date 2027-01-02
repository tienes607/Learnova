<?php

namespace App\Services;

use App\Filament\Support\RevenueReportDateRange;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialAdjustment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Models\Review;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class InstructorReportMetrics
{
    public function __construct(
        private InstructorCourseListService $courseList,
        private InstructorRevenueSummary $revenueSummary,
    ) {}

    /** @return array{summary: array{total: int, published: int, draft: int, pending_review: int, rejected: int}, courses: Collection<int, Course>} */
    public function courseStats(User $instructor): array
    {
        $courses = Course::query()
            ->where('instructor_id', $instructor->getKey())
            ->with([
                'category:id,name',
                'latestSubmission:course_submissions.id,course_submissions.course_id,course_submissions.status,course_submissions.submitted_at',
            ])
            ->withCount([
                'enrollments as learners_count' => fn (Builder $query): Builder => $query
                    ->whereHas('grant', fn (Builder $grant): Builder => $grant->whereNull('revoked_at')),
                'enrollments as reviews_count' => fn (Builder $query): Builder => $query
                    ->whereHas('review', fn (Builder $review): Builder => $review->published()),
            ])
            ->addSelect(['average_rating' => $this->publishedRatingSubquery()])
            ->orderByDesc('updated_at')->orderByDesc('id')->get();

        return ['summary' => $this->courseList->summary($instructor), 'courses' => $courses];
    }

    /**
     * @param  array{q: ?string, course_id: ?int}  $filters
     * @return array{summary: array{unique: int, enrollments: int, recent: int}, courses: Collection<int, Course>, students: LengthAwarePaginator<int, Enrollment>}
     */
    public function studentStats(User $instructor, array $filters): array
    {
        $base = $this->activeInstructorEnrollments($instructor);
        $summary = (clone $base)->selectRaw('COUNT(*) as enrollments')
            ->selectRaw('COUNT(DISTINCT enrollments.user_id) as unique_learners')
            ->selectRaw('SUM(CASE WHEN enrollments.enrolled_at >= ? THEN 1 ELSE 0 END) as recent_enrollments', [now()->subDays(30)])->first();
        $courses = Course::query()->where('instructor_id', $instructor->getKey())
            ->withCount(['enrollments as learners_count' => fn (Builder $query): Builder => $query->whereHas('grant', fn (Builder $grant): Builder => $grant->whereNull('revoked_at'))])
            ->orderByDesc('learners_count')->orderBy('title')->get(['id', 'title', 'status']);
        $students = (clone $base)->with(['learner:id,name,email', 'course:id,title'])
            ->when($filters['course_id'], fn (Builder $query, int $courseId): Builder => $query->where('enrollments.course_id', $courseId))
            ->when($filters['q'], function (Builder $query, string $search): Builder {
                $pattern = '%'.addcslashes($search, '%_\\').'%';

                return $query->whereHas('learner', fn (Builder $learner): Builder => $learner
                    ->where(fn (Builder $match): Builder => $match->where('name', 'like', $pattern)->orWhere('email', 'like', $pattern)));
            })
            ->latest('enrolled_at')->latest('id')->paginate(20)->withQueryString()->fragment('student-list');

        return [
            'summary' => ['unique' => (int) ($summary?->unique_learners ?? 0), 'enrollments' => (int) ($summary?->enrollments ?? 0), 'recent' => (int) ($summary?->recent_enrollments ?? 0)],
            'courses' => $courses,
            'students' => $students,
        ];
    }

    /**
     * @return array{summary: array{total: int, average: ?float}, reviews: LengthAwarePaginator<int, Review>}
     */
    public function reviews(User $instructor): array
    {
        $query = $this->instructorReviewsQuery($instructor);
        $summary = (clone $query)
            ->selectRaw('COUNT(reviews.id) as total_reviews')
            ->selectRaw('AVG(reviews.rating) as average_rating')
            ->first();

        $reviews = $query
            ->with([
                'enrollment.learner:id,name',
                'enrollment.course:id,title,instructor_id',
            ])
            ->orderByDesc('reviews.created_at')
            ->orderByDesc('reviews.id')
            ->paginate(10)
            ->withQueryString();

        return [
            'summary' => [
                'total' => (int) ($summary?->total_reviews ?? 0),
                'average' => $summary?->average_rating === null ? null : round((float) $summary->average_rating, 1),
            ],
            'reviews' => $reviews,
        ];
    }

    /**
     * @return array{summary: array{total: int, average: ?float, rating_counts: array<int, int>}, reviews: LengthAwarePaginator<int, Review>}
     */
    public function courseRating(Course $course): array
    {
        $query = Review::query()
            ->published()
            ->whereHas('enrollment', fn (Builder $enrollment): Builder => $enrollment
                ->where('course_id', $course->getKey()));
        $summary = (clone $query)
            ->selectRaw('COUNT(reviews.id) as total_reviews')
            ->selectRaw('AVG(reviews.rating) as average_rating')
            ->first();
        $counts = (clone $query)
            ->toBase()
            ->selectRaw('reviews.rating, COUNT(*) as review_count')
            ->groupBy('reviews.rating')
            ->pluck('review_count', 'rating');
        $ratingCounts = [];

        foreach (range(1, 5) as $rating) {
            $ratingCounts[$rating] = (int) $counts->get($rating, 0);
        }

        $reviews = $query
            ->with('enrollment.learner:id,name')
            ->orderByDesc('reviews.created_at')
            ->orderByDesc('reviews.id')
            ->paginate(10)
            ->withQueryString();

        return [
            'summary' => [
                'total' => (int) ($summary?->total_reviews ?? 0),
                'average' => $summary?->average_rating === null ? null : round((float) $summary->average_rating, 1),
                'rating_counts' => $ratingCounts,
            ],
            'reviews' => $reviews,
        ];
    }

    /** @param array{startDate?: ?string, endDate?: ?string, period?: ?string} $filters */
    public function revenue(User $instructor, array $filters): array
    {
        [$start, $end] = RevenueReportDateRange::fromFilters($filters);
        $allocations = $this->instructorAllocations($instructor, $start, $end);
        $adjustments = $this->instructorAdjustments($instructor, $start, $end);
        $totals = (clone $allocations)->selectRaw('COALESCE(SUM(revenue_allocations.basis_amount), 0) as payment_total')
            ->selectRaw('COUNT(DISTINCT revenue_allocations.payment_id) as payment_count')
            ->selectRaw('COALESCE(SUM(revenue_allocations.instructor_amount), 0) as earned_total')->first();
        $adjustmentTotal = (string) $adjustments->sum(fn (FinancialAdjustment $adjustment): float => (float) $adjustment->instructor_delta);
        $paidTotal = (string) Payout::query()->where('instructor_id', $instructor->getKey())
            ->where('environment', $this->revenueSummary->environment())->where('status', 'succeeded')
            ->whereBetween('paid_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')])->sum('amount');
        $balance = $this->revenueSummary->calculate($instructor);
        $adjustmentsByCourse = $adjustments->groupBy(fn (FinancialAdjustment $adjustment): int => (int) $adjustment->allocation?->payment?->order?->course_id);
        $courses = (clone $allocations)->join('payments', 'payments.id', '=', 'revenue_allocations.payment_id')
            ->join('orders', 'orders.id', '=', 'payments.order_id')->join('courses', 'courses.id', '=', 'orders.course_id')
            ->select('courses.id', 'courses.title')->selectRaw('COUNT(DISTINCT payments.id) as payment_count')
            ->selectRaw('SUM(revenue_allocations.basis_amount) as payment_total')->selectRaw('SUM(revenue_allocations.instructor_amount) as earned_total')
            ->groupBy('courses.id', 'courses.title')->orderByDesc('payment_total')->get()
            ->each(function (object $course) use ($adjustmentsByCourse): void {
                $course->adjustment_total = (string) $adjustmentsByCourse->get((int) $course->id, collect())->sum(fn (FinancialAdjustment $adjustment): float => (float) $adjustment->instructor_delta);
                $course->payment_total_label = $this->formatAmount((string) $course->payment_total);
                $course->earned_total_label = $this->formatAmount((string) $course->earned_total);
                $course->adjustment_total_label = $this->formatAmount((string) $course->adjustment_total);
            });

        return [
            'start' => $start, 'end' => $end,
            'summary' => [
                'payment_total' => $this->formatAmount((string) $totals->payment_total), 'payment_count' => (int) $totals->payment_count,
                'earned_total' => $this->formatAmount((string) $totals->earned_total), 'adjustment_total' => $this->formatAmount($adjustmentTotal),
                'paid_total' => $this->formatAmount($paidTotal), 'available_total' => $this->revenueSummary->formatAmount($balance['available']),
                'requires_review' => $balance['requires_review'],
            ],
            'courses' => $courses, 'adjustments' => $adjustments,
        ];
    }

    /** @return Builder<Enrollment> */
    private function activeInstructorEnrollments(User $instructor): Builder
    {
        return Enrollment::query()->whereHas('course', fn (Builder $course): Builder => $course->where('instructor_id', $instructor->getKey()))
            ->whereHas('grant', fn (Builder $grant): Builder => $grant->whereNull('revoked_at'));
    }

    /**
     * @return Builder<Review>
     */
    private function instructorReviewsQuery(User $instructor): Builder
    {
        return Review::query()
            ->published()
            ->whereHas('enrollment.course', fn (Builder $course): Builder => $course
                ->where('courses.instructor_id', $instructor->getKey()));
    }

    /** @return Builder<Review> */
    private function publishedRatingSubquery(): Builder
    {
        return Review::query()->join('enrollments as rating_enrollments', 'reviews.enrollment_id', '=', 'rating_enrollments.id')
            ->where('reviews.status', 'published')->whereColumn('rating_enrollments.course_id', 'courses.id')->selectRaw('AVG(reviews.rating)');
    }

    /** @return Builder<RevenueAllocation> */
    private function instructorAllocations(User $instructor, Carbon $start, Carbon $end): Builder
    {
        return RevenueAllocation::query()->where('revenue_allocations.instructor_id', $instructor->getKey())
            ->whereBetween('revenue_allocations.recognized_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')])
            ->whereHas('payment', fn (Builder $payment): Builder => $payment->verifiedSettlement());
    }

    /** @return Collection<int, FinancialAdjustment> */
    private function instructorAdjustments(User $instructor, Carbon $start, Carbon $end): Collection
    {
        return FinancialAdjustment::query()->revenueAdjustments()
            ->whereBetween('financial_adjustments.effective_at', [$start->format('Y-m-d H:i:s.u'), $end->format('Y-m-d H:i:s.u')])
            ->whereHas('allocation', fn (Builder $allocation): Builder => $allocation->where('instructor_id', $instructor->getKey()))
            ->with('allocation.payment.order.course')->orderByDesc('effective_at')->get()
            ->each(function (FinancialAdjustment $adjustment): void {
                $adjustment->instructor_delta_label = $this->formatAmount((string) $adjustment->instructor_delta);
            });
    }

    private function formatAmount(string $amount): string
    {
        return $this->revenueSummary->formatAmount($amount);
    }
}
