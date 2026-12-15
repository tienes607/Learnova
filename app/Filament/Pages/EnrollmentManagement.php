<?php

namespace App\Filament\Pages;

use App\Filament\Support\HasQuickReportPeriods;
use App\Filament\Widgets\EnrollmentCategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentChartWidget;
use App\Filament\Widgets\EnrollmentCoursesTableWidget;
use App\Filament\Widgets\EnrollmentStatsOverview;
use App\Filament\Widgets\PopularCoursesChartWidget;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * FR-72 — Thống kê số lượt ghi danh theo thời gian.
 */
class EnrollmentManagement extends Dashboard
{
    use HasQuickReportPeriods;

    protected static string $routePath = '/enrollments';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $navigationLabel = 'Thống kê ghi danh';

    protected static ?string $title = 'Thống kê ghi danh';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 1;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('panel.admin') ?? false;
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewEnrollments')
                ->label('Xem tất cả ghi danh')
                ->visible(EnrollmentStats::canAccess())
                ->url(fn (): string => EnrollmentStats::getUrl()),
        ];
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
            ], defaultPeriod: 'lastThirtyDays'),
        ]);
    }

    public function getSubheading(): string|Htmlable|null
    {
        if ($this->usesDefaultThirtyDays()) {
            return 'Áp dụng bộ lọc 30 ngày gần nhất.';
        }

        return null;
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            EnrollmentStatsOverview::class,
            EnrollmentChartWidget::make(['showPeriodDetails' => true]),
            EnrollmentCategoryDistributionWidget::class,
            PopularCoursesChartWidget::class,
            EnrollmentCoursesTableWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return [
            'lg' => 2,
        ];
    }
}
