<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\SystemStatsOverview;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use UnitEnum;

/**
 * FR-68 — Tổng hợp số liệu hệ thống dành cho quản trị viên.
 */
class SystemStats extends Dashboard
{
    protected static string $routePath = '/reports/system';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $navigationLabel = 'Thống kê hệ thống';

    protected static ?string $title = 'Thống kê hệ thống';

    protected ?string $subheading = 'Tổng hợp người dùng, khóa học, đơn hàng và các khoản thanh toán đã xác minh.';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 1;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->role === 'admin';
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [SystemStatsOverview::class];
    }
}
