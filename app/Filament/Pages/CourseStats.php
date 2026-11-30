<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\CourseCategoryDistributionWidget;
use App\Filament\Widgets\CourseStatsWidget;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use UnitEnum;

/**
 * FR-71 — Thống kê khóa học theo trạng thái và danh mục.
 */
class CourseStats extends Dashboard
{
    protected static string $routePath = '/reports/courses';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Thống kê khóa học';

    protected static ?string $title = 'Thống kê khóa học';

    protected ?string $subheading = 'Phân bổ khóa học theo trạng thái và danh mục.';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 4;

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
        return [
            CourseStatsWidget::class,
            CourseCategoryDistributionWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return [
            'md' => 2,
        ];
    }
}
