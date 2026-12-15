<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class InstructorDashboardMetrics
{
    public function __construct(
        private InstructorCourseListService $courseList,
        private InstructorRevenueSummary $revenueSummary,
    ) {}

    /**
     * @return array{
     *     courses: array{total: int, published: int, draft: int, pending_review: int, rejected: int},
     *     learners: array{unique: int, enrollments: int, recent_enrollments: int},
     *     reviews: array{average: ?float, count: int},
     *     revenue: array{earned: string, paid: string, available: string, requires_review: bool, payouts_blocked: bool},
     *     monthly_revenue: array<int, array{label: string, amount: string, amount_label: string, bar_height: int}>,
     *     recent_courses: Collection<int, Course>,
     *     period_label: string
     * }
     */
    public function forInstructor(User $instructor): array
    {
        $now = now();
        $recentSince = $now->copy()->subDays(30);
        $periodStart = $now->copy()->startOfMonth()->subMonths(5);

        $enrollmentMetrics = Enrollment::query()
            ->whereHas('course', fn (Builder $courses): Builder => $courses->where('instructor_id', $instructor->getKey()))
            ->whereHas('grant', fn (Builder $grant): Builder => $grant->whereNull('revoked_at'))
            ->selectRaw('COUNT(DISTINCT enrollments.user_id) as unique_learners')
            ->selectRaw('COUNT(*) as enrollment_count')
            ->selectRaw('SUM(CASE WHEN enrollments.enrolled_at >= ? THEN 1 ELSE 0 END) as recent_enrollments', [$recentSince])
            ->first();

        $reviewMetrics = Review::query()
            ->published()
            ->join('enrollments', 'reviews.enrollment_id', '=', 'enrollments.id')
            ->join('courses', 'enrollments.course_id', '=', 'courses.id')
            ->where('courses.instructor_id', $instructor->getKey())
            ->selectRaw('COUNT(reviews.id) as review_count')
            ->selectRaw('AVG(reviews.rating) as average_rating')
            ->first();

        $balances = $this->revenueSummary->calculate($instructor);

        return [
            'courses' => $this->courseList->summary($instructor),
            'learners' => [
                'unique' => (int) ($enrollmentMetrics?->unique_learners ?? 0),
                'enrollments' => (int) ($enrollmentMetrics?->enrollment_count ?? 0),
                'recent_enrollments' => (int) ($enrollmentMetrics?->recent_enrollments ?? 0),
            ],
            'reviews' => [
                'average' => $reviewMetrics?->average_rating === null ? null : round((float) $reviewMetrics->average_rating, 1),
                'count' => (int) ($reviewMetrics?->review_count ?? 0),
            ],
            'revenue' => [
                'earned' => $this->revenueSummary->formatAmount($balances['earned']),
                'paid' => $this->revenueSummary->formatAmount($balances['paid']),
                'available' => $this->revenueSummary->formatAmount($balances['available']),
                'requires_review' => $balances['requires_review'],
                'payouts_blocked' => $balances['payouts_blocked'],
            ],
            'monthly_revenue' => $this->monthlyRevenue($instructor, $periodStart, $now, $balances['requires_review']),
            'recent_courses' => Course::query()
                ->where('instructor_id', $instructor->getKey())
                ->with('latestSubmission:course_submissions.id,course_submissions.course_id,course_submissions.status,course_submissions.submitted_at')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit(3)
                ->get(),
            'period_label' => $periodStart->format('m/Y').' – '.$now->format('m/Y'),
        ];
    }

    /**
     * @return array<int, array{label: string, amount: string, amount_label: string, bar_height: int}>
     */
    private function monthlyRevenue(User $instructor, Carbon $periodStart, Carbon $now, bool $requiresReview): array
    {
        $totals = collect();

        if (! $requiresReview) {
            $totals = $this->revenueSummary->eligibleAllocations()
                ->where('revenue_allocations.instructor_id', $instructor->getKey())
                ->whereBetween('revenue_allocations.recognized_at', [
                    $periodStart->format('Y-m-d H:i:s.u'),
                    $now->format('Y-m-d H:i:s.u'),
                ])
                ->selectRaw("DATE_FORMAT(revenue_allocations.recognized_at, '%Y-%m') as period")
                ->selectRaw('SUM(revenue_allocations.instructor_amount) as amount')
                ->groupByRaw("DATE_FORMAT(revenue_allocations.recognized_at, '%Y-%m')")
                ->get()
                ->pluck('amount', 'period');
        }

        $months = [];
        $month = $periodStart->copy();
        for ($index = 0; $index < 6; $index++) {
            $period = $month->format('Y-m');
            $amount = $this->integerAmount((string) $totals->get($period, '0'));
            $months[] = [
                'label' => 'Thg '.$month->format('n'),
                'amount' => $amount,
                'amount_label' => $this->revenueSummary->formatAmount($amount),
                'bar_height' => 0,
            ];
            $month->addMonth();
        }

        $maximum = max(array_map(static fn (array $entry): float => (float) $entry['amount'], $months));
        foreach ($months as &$entry) {
            $entry['bar_height'] = $maximum === 0.0
                ? 4
                : max(8, (int) round(((float) $entry['amount'] / $maximum) * 100));
        }
        unset($entry);

        return $months;
    }

    private function integerAmount(string $amount): string
    {
        return explode('.', $amount, 2)[0];
    }
}
