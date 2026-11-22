<?php

namespace App\Filament\Widgets;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LearnovaOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $totalCourses = Course::query()->whereNull('deleted_at')->count();
        $publishedCourses = Course::query()->whereNull('deleted_at')->where('status', 'published')->count();
        $pendingCourses = Course::query()->whereNull('deleted_at')->where('status', 'pending')->count();

        $totalStudents = User::query()->where('role', 'student')->count();
        $totalInstructors = User::query()->where('role', 'instructor')->count();

        $totalEnrollments = Enrollment::query()->count();

        $paidOrders = Order::query()->whereNotNull('paid_at')->count();
        $totalRevenue = Order::query()->whereNotNull('paid_at')->sum('amount');

        $totalReviews = Review::query()->whereNull('deleted_at')->count();
        $avgRating = Review::query()->whereNull('deleted_at')->avg('rating');

        return [
            Stat::make('Tổng Khóa học', number_format($totalCourses))
                ->description("$publishedCourses đã xuất bản · $pendingCourses chờ duyệt")
                ->descriptionIcon('heroicon-o-book-open')
                ->color('primary'),

            Stat::make('Học viên', number_format($totalStudents))
                ->description("$totalInstructors giảng viên đã đăng ký")
                ->descriptionIcon('heroicon-o-users')
                ->color('success'),

            Stat::make('Lượt ghi danh', number_format($totalEnrollments))
                ->description('Tổng số enrollment trong hệ thống')
                ->descriptionIcon('heroicon-o-academic-cap')
                ->color('info'),

            Stat::make('Đơn đã thanh toán', number_format($paidOrders))
                ->description('Doanh thu: '.number_format($totalRevenue, 0, ',', '.').' ₫')
                ->descriptionIcon('heroicon-o-banknotes')
                ->color('warning'),

            Stat::make('Đánh giá', number_format($totalReviews))
                ->description('Điểm TB: '.number_format($avgRating ?? 0, 1).' ⭐')
                ->descriptionIcon('heroicon-o-star')
                ->color('secondary'),
        ];
    }
}
