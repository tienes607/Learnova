<?php

namespace App\Filament\Widgets;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
use Carbon\Carbon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * FR-67 / FR-68 / FR-69 / FR-70 / FR-71 / FR-72 / FR-73
 *
 * Hiển thị các chỉ số KPI vận hành tổng quan của hệ thống.
 * Dữ liệu được làm mới mỗi khi tải trang (FR-67 BR01).
 *
 * FR-68 BR01: Doanh thu chỉ tính từ giao dịch thanh toán đã xác minh thành công.
 * FR-69 BR01: Phân biệt tổng tiền thanh toán thành công với doanh thu sau hoàn tiền.
 * FR-70 BR01: Thống kê user bao gồm cả học viên và giảng viên.
 * FR-71 BR01: Mỗi khóa học chỉ thuộc một danh mục chính.
 * FR-72 BR01: Một enrollment vào 1 khóa học tính 1 lượt.
 * FR-73 BR01: Rating trung bình làm tròn đến 1 chữ số thập phân.
 */
class AdminKpiOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;
        $orderStatus = $this->pageFilters['orderStatus'] ?? null;
        $categoryId = $this->pageFilters['categoryId'] ?? null;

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

        // FR-73 BR01: Rating trung bình làm tròn đến 1 chữ số thập phân
        $reviewsQuery = Review::query()
            ->whereNull('deleted_at')
            ->when($start, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('created_at', '<=', $end))
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'enrollment.course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ));

        $avgRating = round((clone $reviewsQuery)->avg('rating') ?? 0, 1);
        $totalReviews = (clone $reviewsQuery)->count();

        // Sparkline: Doanh thu 12 tháng gần nhất (theo tháng)
        $revenueChart = $this->getMonthlyRevenueChart($orderStatus, $categoryId);

        // Sparkline: Lượt ghi danh 12 tháng gần nhất
        $enrollmentChart = $this->getMonthlyEnrollmentChart($categoryId);

        // Sparkline: Số khóa học mới publish 12 tháng gần nhất
        $courseChart = $this->getMonthlyCourseChart($categoryId);

        // Sparkline: Số cảnh báo (pending reports) 12 tháng gần nhất
        $alertChart = $this->getMonthlyAlertChart($categoryId);

        return [
            // FR-68 / FR-69: Tổng tiền thanh toán xác minh (không gọi là doanh thu ròng)
            Stat::make('Tổng tiền thanh toán xác minh', number_format($totalVerifiedRevenue, 0, ',', '.').' ₫')
                ->description(
                    'IPN xác nhận · Hoàn tiền: '
                    .number_format($totalAdjustments, 0, ',', '.').' ₫'
                )
                ->descriptionIcon('heroicon-o-banknotes')
                ->descriptionColor('success')
                ->icon('heroicon-o-banknotes')
                ->chart($revenueChart)
                ->chartColor('success')
                ->color('success'),

            // FR-70 / FR-72: Học viên mới ghi danh tháng này
            Stat::make('Học viên mới ghi danh', number_format($newEnrollmentsCount))
                ->description('Tổng tích lũy: '.number_format($totalStudents).' học viên')
                ->descriptionIcon('heroicon-o-academic-cap')
                ->descriptionColor('primary')
                ->icon('heroicon-o-users')
                ->chart($enrollmentChart)
                ->chartColor('primary')
                ->color('primary'),

            // FR-71: Khóa học đang hoạt động
            Stat::make('Khóa học đang hoạt động', number_format($totalCourses))
                ->description($publishedCourses.' mở bán · '.$draftAndArchived.' nháp/lưu trữ')
                ->descriptionIcon('heroicon-o-book-open')
                ->descriptionColor('info')
                ->icon('heroicon-o-book-open')
                ->chart($courseChart)
                ->chartColor('info')
                ->color('info'),

            // FR-73 / Cảnh báo vi phạm
            Stat::make('Cảnh báo cần xử lý gấp', number_format($pendingReports))
                ->description(
                    'Chờ xử lý · Đánh giá: '
                    .$avgRating.' ★ ('.number_format($totalReviews).')'
                )
                ->descriptionIcon('heroicon-o-exclamation-triangle')
                ->descriptionColor($pendingReports > 5 ? 'danger' : 'warning')
                ->icon('heroicon-o-shield-exclamation')
                ->chart($alertChart)
                ->chartColor($pendingReports > 5 ? 'danger' : 'warning')
                ->color($pendingReports > 5 ? 'danger' : 'warning'),
        ];
    }

    /**
     * Doanh thu 12 tháng gần nhất (triệu đồng, để sparkline đẹp hơn).
     *
     * @return array<float>
     */
    private function getMonthlyRevenueChart(mixed $orderStatus = null, mixed $categoryId = null): array
    {
        $months = collect(range(11, 0))->map(fn (int $i): Carbon => now()->startOfMonth()->subMonths($i));

        return $months->map(function (Carbon $month) use ($orderStatus, $categoryId): float {
            $total = Payment::query()
                ->where('status', 'succeeded')
                ->whereNotNull('verified_at')
                ->whereYear('succeeded_at', $month->year)
                ->whereMonth('succeeded_at', $month->month)
                ->when(filled($orderStatus), fn ($query) => $query->whereHas(
                    'order',
                    fn ($orderQuery) => $orderQuery->where('status', $orderStatus),
                ))
                ->when(filled($categoryId), fn ($query) => $query->whereHas(
                    'order.course',
                    fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
                ))
                ->sum('amount');

            return (float) ($total / 1_000_000); // quy về triệu
        })->values()->all();
    }

    /**
     * Số lượt ghi danh 12 tháng gần nhất.
     *
     * @return array<float>
     */
    private function getMonthlyEnrollmentChart(mixed $categoryId = null): array
    {
        $months = collect(range(11, 0))->map(fn (int $i): Carbon => now()->startOfMonth()->subMonths($i));

        return $months->map(fn (Carbon $month): float => (float) Enrollment::query()
            ->whereYear('enrolled_at', $month->year)
            ->whereMonth('enrolled_at', $month->month)
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ))
            ->count()
        )->values()->all();
    }

    /**
     * Số khóa học được publish 12 tháng gần nhất.
     *
     * @return array<float>
     */
    private function getMonthlyCourseChart(mixed $categoryId = null): array
    {
        $months = collect(range(11, 0))->map(fn (int $i): Carbon => now()->startOfMonth()->subMonths($i));

        return $months->map(fn (Carbon $month): float => (float) Course::query()
            ->whereNull('deleted_at')
            ->whereIn('status', ['published', 'approved'])
            ->whereYear('created_at', $month->year)
            ->whereMonth('created_at', $month->month)
            ->when(filled($categoryId), fn ($query) => $query->where('category_id', $categoryId))
            ->count()
        )->values()->all();
    }

    /**
     * Số báo cáo vi phạm mới 12 tháng gần nhất.
     *
     * @return array<float>
     */
    private function getMonthlyAlertChart(mixed $categoryId = null): array
    {
        $months = collect(range(11, 0))->map(fn (int $i): Carbon => now()->startOfMonth()->subMonths($i));

        return $months->map(fn (Carbon $month): float => (float) ReviewReport::query()
            ->whereYear('created_at', $month->year)
            ->whereMonth('created_at', $month->month)
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'review.enrollment.course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ))
            ->count()
        )->values()->all();
    }
}
