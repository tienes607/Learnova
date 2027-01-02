<?php

namespace App\Services;

use App\Filament\Support\ReportDateRange;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Models\ReviewReport;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class AdminDashboardMetrics
{
    public const ORDER_STATUSES = [
        'paid' => 'Đã thanh toán',
        'pending' => 'Chờ thanh toán',
        'cancelled' => 'Đã hủy',
        'expired' => 'Hết hạn',
    ];

    public function __construct(private ReviewStatsMetrics $reviewStats) {}

    /**
     * @param  array{startDate?: ?string, endDate?: ?string, period?: ?string, orderStatus?: ?string, categoryId?: int|string|null}  $filters
     * @return array{verifiedRevenue: int, adjustments: int, newEnrollments: int, enrolledStudents: int, students: int, publishedCourses: int, courses: int, draftAndArchived: int, pendingReports: int, averageRating: float, reviews: int}
     */
    public function summary(array $filters): array
    {
        $startDate = $filters['startDate'] ?? null;
        $endDate = $filters['endDate'] ?? null;
        $orderStatus = $filters['orderStatus'] ?? null;
        $categoryId = $filters['categoryId'] ?? null;

        $start = filled($startDate) ? Carbon::parse((string) $startDate)->startOfDay() : null;
        $end = filled($endDate) ? Carbon::parse((string) $endDate)->endOfDay() : null;

        $totalVerifiedRevenue = $this->verifiedPayments($orderStatus, $categoryId)
            ->when($start, fn ($query) => $query->where('succeeded_at', '>=', $start->format('Y-m-d H:i:s.u')))
            ->when($end, fn ($query) => $query->where('succeeded_at', '<=', $end->format('Y-m-d H:i:s.u')))
            ->sum('amount');

        // FR-69 BR01: Tính riêng hoàn tiền / điều chỉnh để hiển thị rõ ràng
        $totalAdjustments = FinancialAdjustment::query()
            ->revenueAdjustments()
            ->when($start, fn ($query) => $query->where('effective_at', '>=', $start->format('Y-m-d H:i:s.u')))
            ->when($end, fn ($query) => $query->where('effective_at', '<=', $end->format('Y-m-d H:i:s.u')))
            ->when(filled($orderStatus) || filled($categoryId), fn ($query) => $query->whereHas(
                'allocation.payment.order',
                function ($orderQuery) use ($orderStatus, $categoryId): void {
                    $orderQuery
                        ->when(filled($orderStatus), fn ($q) => $q->where('status', $orderStatus))
                        ->when(filled($categoryId), fn ($q) => $q->whereHas(
                            'course',
                            fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
                        ));
                },
            ))
            ->sum('basis_delta');

        // FR-70 / FR-72: Học viên mới ghi danh (theo khoảng lọc hoặc tháng hiện tại)
        $newEnrollmentsQuery = Enrollment::query()
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ));

        if ($start || $end) {
            $newEnrollmentsQuery
                ->when($start, fn ($query) => $query->where('enrolled_at', '>=', $start))
                ->when($end, fn ($query) => $query->where('enrolled_at', '<=', $end));
        } elseif (! ReportDateRange::isAllTime($filters)) {
            $newEnrollmentsQuery
                ->whereMonth('enrolled_at', now()->month)
                ->whereYear('enrolled_at', now()->year);
        }

        $enrollments = $newEnrollmentsQuery->toBase()
            ->selectRaw('COUNT(*) AS total, COUNT(DISTINCT user_id) AS learners')->first();

        $totalStudents = User::query()
            ->where('role', 'student')
            ->whereNull('deleted_at')
            ->count();

        // FR-71: Khóa học phân theo trạng thái
        $baseCoursesQuery = Course::query()
            ->whereNull('deleted_at')
            ->when($start, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('created_at', '<=', $end))
            ->when(filled($categoryId), fn ($query) => $query->where('category_id', $categoryId));

        $publishedCourses = (clone $baseCoursesQuery)
            ->where('status', 'published')
            ->whereNotNull('published_revision_id')->whereNull('blocked_at')
            ->count();

        $totalCourses = (clone $baseCoursesQuery)->count();

        $draftAndArchived = (clone $baseCoursesQuery)
            ->whereIn('status', ['draft', 'unpublished', 'rejected'])
            ->count();

        // Cảnh báo: báo cáo vi phạm chờ xử lý
        $pendingReports = ReviewReport::query()
            ->where('status', 'pending')
            ->when($start, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('created_at', '<=', $end))
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'review.enrollment.course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ))
            ->count();

        // FR-73 BR01: Dùng chung cách tính và làm tròn với báo cáo đánh giá.
        $reviewSummary = $this->reviewStats->summary($start, $end, $categoryId);

        return [
            'verifiedRevenue' => (int) $totalVerifiedRevenue,
            'adjustments' => (int) $totalAdjustments,
            'newEnrollments' => (int) $enrollments->total,
            'enrolledStudents' => (int) $enrollments->learners,
            'students' => $totalStudents,
            'publishedCourses' => $publishedCourses,
            'courses' => $totalCourses,
            'draftAndArchived' => $draftAndArchived,
            'pendingReports' => $pendingReports,
            'averageRating' => $reviewSummary['average_rating'],
            'reviews' => $reviewSummary['total_reviews'],
        ];
    }

    /**
     * @param  array{orderStatus?: ?string, categoryId?: int|string|null}  $filters
     * @return array{revenue: list<float>, enrollment: list<float>, course: list<float>, alert: list<float>}
     */
    public function monthlyCharts(array $filters): array
    {
        $firstMonth = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        $categoryId = $filters['categoryId'] ?? null;
        $inCategory = fn (Builder $query): Builder => $query->where('category_id', $categoryId);
        $payments = $this->verifiedPayments($filters['orderStatus'] ?? null, $categoryId);
        $enrollments = Enrollment::query()
            ->when(filled($categoryId), fn (Builder $query): Builder => $query->whereHas('course', $inCategory));
        $courses = Course::query()
            ->where('status', 'published')
            ->whereNotNull('published_revision_id')->whereNull('blocked_at')
            ->when(filled($categoryId), $inCategory);
        $reports = ReviewReport::query()
            ->when(filled($categoryId), fn (Builder $query): Builder => $query->whereHas('review.enrollment.course', $inCategory));

        return [
            'revenue' => $this->monthlyTotals($payments, 'succeeded_at', $firstMonth, 'SUM(amount) / 1000000'),
            'enrollment' => $this->monthlyTotals($enrollments, 'enrolled_at', $firstMonth, 'COUNT(DISTINCT user_id)'),
            'course' => $this->monthlyTotals($courses, 'created_at', $firstMonth),
            'alert' => $this->monthlyTotals($reports, 'created_at', $firstMonth),
        ];
    }

    /** @return Builder<Payment> */
    private function verifiedPayments(?string $orderStatus, int|string|null $categoryId): Builder
    {
        return Payment::query()->verifiedSettlement()
            ->when(filled($orderStatus), fn (Builder $query): Builder => $query->whereHas(
                'order', fn (Builder $order): Builder => $order->where('status', $orderStatus),
            ))
            ->when(filled($categoryId), fn (Builder $query): Builder => $query->whereHas(
                'order.course', fn (Builder $course): Builder => $course->where('category_id', $categoryId),
            ));
    }

    /** @return list<float> */
    private function monthlyTotals(Builder $query, string $dateColumn, CarbonImmutable $firstMonth, string $aggregate = 'COUNT(*)'): array
    {
        $totals = $query->where($dateColumn, '>=', $firstMonth)
            ->where($dateColumn, '<', $firstMonth->addYear())
            ->selectRaw("DATE_FORMAT({$dateColumn}, '%Y-%m') AS month_key, {$aggregate} AS total")
            ->groupBy('month_key')
            ->toBase()->pluck('total', 'month_key');

        $series = [];
        for ($offset = 0; $offset < 12; $offset++) {
            $month = $firstMonth->addMonths($offset)->format('Y-m');
            $series[] = (float) $totals->get($month, 0);
        }

        return $series;
    }
}
