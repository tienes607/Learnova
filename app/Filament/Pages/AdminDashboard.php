<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AdminKpiOverview;
use App\Filament\Widgets\AlertsWidget;
use App\Filament\Widgets\CategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentChartWidget;
use App\Filament\Widgets\RecentOrdersWidget;
use App\Filament\Widgets\RevenueChartWidget;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;

/**
 * FR-67 — Admin Dashboard (Tổng quan Quản trị & Vận hành)
 *
 * Trang tổng quan hiển thị các chỉ số vận hành chính của toàn hệ thống.
 * Chỉ dành cho Quản trị viên.
 */
class AdminDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $navigationLabel = 'Tổng quan';

    protected static ?string $title = 'Tổng quan Quản trị & Vận hành';

    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.pages.admin-dashboard';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->role === 'admin';
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            AdminKpiOverview::class,
            RevenueChartWidget::class,
            EnrollmentChartWidget::class,
            CategoryDistributionWidget::class,
            RecentOrdersWidget::class,
            AlertsWidget::class,
        ];
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }
}
