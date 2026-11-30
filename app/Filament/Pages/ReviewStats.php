<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\ReviewStatsWidget;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use UnitEnum;

/**
 * FR-73 — Thống kê số lượng đánh giá và điểm trung bình toàn hệ thống.
 */
class ReviewStats extends Dashboard
{
    protected static string $routePath = '/reports/reviews';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?string $navigationLabel = 'Thống kê đánh giá';

    protected static ?string $title = 'Thống kê đánh giá';

    protected ?string $subheading = 'Tổng số đánh giá và điểm trung bình trên toàn hệ thống.';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 6;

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
        return [ReviewStatsWidget::class];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
