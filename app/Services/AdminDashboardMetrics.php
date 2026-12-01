<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Models\ReviewReport;
use App\Models\User;
use Carbon\Carbon;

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
     * @param  array{startDate?: ?string, endDate?: ?string, orderStatus?: ?string, categoryId?: int|string|null}  $filters
     * @return array{verifiedRevenue: int, adjustments: int, newEnrollments: int, students: int, publishedCourses: int, courses: int, draftAndArchived: int, pendingReports: int, averageRating: float, reviews: int}
     */
    public function summary(array $filters): array
    {
        $startDate = $filters['startDate'] ?? null;
        $endDate = $filters['endDate'] ?? null;
        $orderStatus = $filters['orderStatus'] ?? null;
        $categoryId = $filters['categoryId'] ?? null;

        $start = filled($startDate) ? Carbon::parse((string) $startDate)->startOfDay() : null;
        $end = filled($endDate) ? Carbon::parse((string) $endDate)->endOfDay() : null;

        // FR-68 / FR-69: Chỉ tính giao dịch MoMo đã xác minh thành công qua IPN
        $totalVerifiedRevenue = Payment::query()
            ->where('status', 'succeeded')
            ->whereNotNull('verified_at')
            ->when($start, fn ($query) => $query->where('succeeded_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('succeeded_at', '<=', $end))
            ->when(filled($orderStatus), fn ($query) => $query->whereHas(
                'order',
                fn ($orderQuery) => $orderQuery->where('status', $orderStatus),
            ))
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'order.course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ))
            ->sum('amount');

        // FR-69 BR01: Tính riêng hoàn tiền / điều chỉnh để hiển thị rõ ràng
        $totalAdjustments = FinancialAdjustment::query()
            ->whereIn('kind', ['manual', 'reversal'])
            ->when($start, fn ($query) => $query->where('effective_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('effective_at', '<=', $end))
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
        } else {
            $newEnrollmentsQuery
                ->whereMonth('enrolled_at', now()->month)
                ->whereYear('enrolled_at', now()->year);
        }

        $newEnrollmentsCount = $newEnrollmentsQuery->count();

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
            'newEnrollments' => $newEnrollmentsCount,
            'students' => $totalStudents,
            'publishedCourses' => $publishedCourses,
            'courses' => $totalCourses,
            'draftAndArchived' => $draftAndArchived,
            'pendingReports' => $pendingReports,
            'averageRating' => $reviewSummary['average_rating'],
            'reviews' => $reviewSummary['total_reviews'],
        ];
    }
}
