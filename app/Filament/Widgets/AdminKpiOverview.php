<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CourseStats;
use App\Filament\Pages\EnrollmentManagement;
use App\Filament\Pages\RevenueStats;
use App\Filament\Resources\ReviewReports\ReviewReportResource;
use App\Filament\Support\HandlesStatsLoadFailures;
use App\Services\AdminDashboardMetrics;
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
    use HandlesStatsLoadFailures;
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $metrics = app(AdminDashboardMetrics::class);
        $filters = $this->pageFilters ?? [];
        $summary = $metrics->summary($filters);
        $charts = $metrics->monthlyCharts($filters);

        return [
            // FR-68 / FR-69: Tổng tiền thanh toán xác minh (không gọi là doanh thu ròng)
            Stat::make('Tổng tiền thanh toán xác minh', number_format($summary['verifiedRevenue'], 0, ',', '.').' ₫')
                ->description(
                    'VNPAY xác nhận · Hoàn tiền và điều chỉnh: '
                    .number_format($summary['adjustments'], 0, ',', '.').' ₫'
                )
                ->descriptionIcon('heroicon-o-banknotes')
                ->descriptionColor('success')
                ->icon('heroicon-o-banknotes')
                ->url(fn (): ?string => RevenueStats::canAccess() ? RevenueStats::getUrl() : null)
                ->chart($charts['revenue'])
                ->chartColor('success')
                ->color('success'),

            // FR-70 / FR-72: Học viên mới ghi danh tháng này
            Stat::make('Học viên ghi danh', number_format($summary['enrolledStudents']))
                ->description(number_format($summary['newEnrollments']).' lượt ghi danh · '.number_format($summary['students']).' học viên toàn hệ thống')
                ->descriptionIcon('heroicon-o-academic-cap')
                ->descriptionColor('primary')
                ->icon('heroicon-o-users')
                ->url(fn (): ?string => EnrollmentManagement::canAccess() ? EnrollmentManagement::getUrl() : null)
                ->chart($charts['enrollment'])
                ->chartColor('primary')
                ->color('primary'),

            // FR-71: Khóa học đang hoạt động
            Stat::make('Khóa học đang mở bán', number_format($summary['publishedCourses']))
                ->description($summary['courses'].' khóa học · '.$summary['draftAndArchived'].' nháp/lưu trữ')
                ->descriptionIcon('heroicon-o-book-open')
                ->descriptionColor('info')
                ->icon('heroicon-o-book-open')
                ->url(fn (): ?string => CourseStats::canAccess() ? CourseStats::getUrl() : null)
                ->chart($charts['course'])
                ->chartColor('info')
                ->color('info'),

            // FR-73 / Cảnh báo vi phạm
            Stat::make('Cảnh báo cần xử lý gấp', number_format($summary['pendingReports']))
                ->description(
                    'Chờ xử lý · Đánh giá: '
                    .$summary['averageRating'].' ★ ('.number_format($summary['reviews']).')'
                )
                ->descriptionIcon('heroicon-o-exclamation-triangle')
                ->descriptionColor($summary['pendingReports'] > 5 ? 'danger' : 'warning')
                ->icon('heroicon-o-shield-exclamation')
                ->url(fn (): ?string => ReviewReportResource::canViewAny() ? ReviewReportResource::getUrl('index', ['tab' => 'pending']) : null)
                ->chart($charts['alert'])
                ->chartColor($summary['pendingReports'] > 5 ? 'danger' : 'warning')
                ->color($summary['pendingReports'] > 5 ? 'danger' : 'warning'),
        ];
    }
}
