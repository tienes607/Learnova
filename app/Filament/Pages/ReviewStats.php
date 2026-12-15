<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Support\HasQuickReportPeriods;
use App\Filament\Widgets\FiveStarCoursesWidget;
use App\Filament\Widgets\LowRatedCoursesWidget;
use App\Filament\Widgets\ReviewStatsWidget;
use App\Filament\Widgets\ReviewTrendChartWidget;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use UnitEnum;

/**
 * FR-73 — Thống kê số lượng đánh giá và điểm trung bình toàn hệ thống.
 */
class ReviewStats extends Dashboard
{
    use HasQuickReportPeriods;

    protected static string $routePath = '/reports/reviews';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?string $navigationLabel = 'Thống kê đánh giá';

    protected static ?string $title = 'Thống kê đánh giá';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 6;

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
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewReviews')
                ->label('Xem tất cả đánh giá')
                ->color('gray')
                ->url(fn (): string => ReviewResource::getUrl()),
        ];
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            ReviewStatsWidget::class,
            ReviewTrendChartWidget::class,
            FiveStarCoursesWidget::class,
            LowRatedCoursesWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
