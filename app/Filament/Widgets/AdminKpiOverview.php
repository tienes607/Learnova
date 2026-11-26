<?php

namespace App\Filament\Widgets;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\User;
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
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        // FR-68 / FR-69: Chỉ tính giao dịch MoMo đã xác minh thành công qua IPN
        $totalVerifiedRevenue = Payment::query()
            ->where('status', 'succeeded')
            ->whereNotNull('verified_at')
            ->sum('amount');

        // FR-69 BR01: Tính riêng hoàn tiền / điều chỉnh để hiển thị rõ ràng
        $totalAdjustments = FinancialAdjustment::query()
            ->whereIn('kind', ['manual', 'reversal'])
            ->sum('basis_delta');

        // FR-70 / FR-72: Học viên mới ghi danh (enrollment) trong tháng hiện tại
        $newEnrollmentsThisMonth = Enrollment::query()
            ->whereMonth('enrolled_at', now()->month)
            ->whereYear('enrolled_at', now()->year)
            ->count();

        $totalStudents = User::query()
            ->where('role', 'student')
            ->whereNull('deleted_at')
            ->count();

        // FR-71: Khóa học phân theo trạng thái
        $publishedCourses = Course::query()
            ->whereNull('deleted_at')
            ->where('status', 'published')
            ->count();

        $totalCourses = Course::query()
            ->whereNull('deleted_at')
            ->count();

        $draftAndArchived = Course::query()
            ->whereNull('deleted_at')
            ->whereIn('status', ['draft', 'unpublished', 'rejected'])
            ->count();

        // Cảnh báo: báo cáo vi phạm chờ xử lý
        $pendingReports = ReviewReport::query()
            ->where('status', 'pending')
            ->count();

        // FR-73 BR01: Rating trung bình làm tròn đến 1 chữ số thập phân
        $avgRating = round(
            Review::query()->whereNull('deleted_at')->avg('rating') ?? 0,
            1
        );
        $totalReviews = Review::query()->whereNull('deleted_at')->count();

        return [
            // FR-68 / FR-69: Tổng tiền thanh toán xác minh (không gọi là doanh thu ròng)
            Stat::make('Tổng tiền thanh toán xác minh', number_format($totalVerifiedRevenue, 0, ',', '.').' ₫')
                ->description(
                    'Chỉ tính giao dịch đã xác nhận qua IPN · Hoàn tiền/điều chỉnh: '
                    .number_format($totalAdjustments, 0, ',', '.').' ₫'
                )
                ->descriptionIcon('heroicon-o-banknotes')
                ->color('success'),

            // FR-70 / FR-72: Học viên mới ghi danh tháng này
            Stat::make('Học viên mới ghi danh', number_format($newEnrollmentsThisMonth))
                ->description('Tổng học viên tích lũy: '.number_format($totalStudents).' tài khoản')
                ->descriptionIcon('heroicon-o-academic-cap')
                ->color('primary'),

            // FR-71: Khóa học đang hoạt động
            Stat::make('Khóa học đang hoạt động', number_format($totalCourses))
                ->description($publishedCourses.' mở bán · '.$draftAndArchived.' bản nháp & lưu trữ')
                ->descriptionIcon('heroicon-o-book-open')
                ->color('info'),

            // FR-73 / Cảnh báo vi phạm
            Stat::make('Cảnh báo cần xử lý gấp', number_format($pendingReports))
                ->description(
                    'Báo cáo vi phạm chờ xử lý · Đánh giá TB: '
                    .$avgRating.' ★ ('.number_format($totalReviews).' lượt)'
                )
                ->descriptionIcon('heroicon-o-exclamation-triangle')
                ->color($pendingReports > 5 ? 'danger' : 'warning'),
        ];
    }
}
