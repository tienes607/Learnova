<?php

namespace App\Filament\Pages;

use App\Filament\Support\HasQuickReportPeriods;
use App\Filament\Widgets\CourseCategoryDistributionWidget;
use App\Filament\Widgets\CourseCategoryStatusChartWidget;
use App\Filament\Widgets\CourseCreationChartWidget;
use App\Filament\Widgets\CourseStatsOverview;
use App\Filament\Widgets\CourseStatsWidget;
use App\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use UnitEnum;

/**
 * FR-71 — Thống kê khóa học theo trạng thái và danh mục.
 */
class CourseStats extends Dashboard
{
    use HasQuickReportPeriods;

    protected static string $routePath = '/reports/courses';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Thống kê khóa học';

    protected static ?string $title = 'Thống kê khóa học';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 4;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('reports.view') ?? false;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            $this->reportFiltersSection([
                Select::make('categoryId')
                    ->label('Danh mục khóa học')
                    ->placeholder('Tất cả danh mục')
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
            ], defaultPeriod: null),
        ]);
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            CourseStatsOverview::class,
            CourseStatsWidget::class,
            CourseCategoryDistributionWidget::class,
            CourseCreationChartWidget::class,
            CourseCategoryStatusChartWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return [
            'md' => 2,
        ];
    }
}
