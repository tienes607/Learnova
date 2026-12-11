<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Widgets\FiveStarCoursesWidget;
use App\Filament\Widgets\LowRatedCoursesWidget;
use App\Filament\Widgets\ReviewStatsWidget;
use App\Filament\Widgets\ReviewTrendChartWidget;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use UnitEnum;

/**
 * FR-73 — Thống kê số lượng đánh giá và điểm trung bình toàn hệ thống.
 */
class ReviewStats extends Dashboard
{
    use HasFiltersForm;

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
            Section::make('Bộ lọc')
                ->schema([
                    Actions::make($this->quickPeriodActions())
                        ->key('quickPeriods')
                        ->columnSpanFull(),
                    DatePicker::make('startDate')
                        ->label('Từ ngày')
                        ->maxDate(fn (Get $get): mixed => $get('endDate') ?: today()),
                    DatePicker::make('endDate')
                        ->label('Đến ngày')
                        ->minDate(fn (Get $get): mixed => $get('startDate') ?: null)
                        ->maxDate(today()),
                    Select::make('categoryId')
                        ->label('Danh mục khóa học')
                        ->placeholder('Tất cả danh mục')
                        ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                ])
                ->columns(['md' => 3])
                ->footerActions([
                    Action::make('clearFilters')
                        ->label('Xóa bộ lọc')
                        ->color('gray')
                        ->size('sm')
                        ->disabled(fn (): bool => ! array_filter($this->filters ?? []))
                        ->action(fn () => $this->clearFilters()),
                ])
                ->footerActionsAlignment(Alignment::End)
                ->columnSpanFull(),
        ]);
    }

    public function clearFilters(): void
    {
        $this->filters = null;

        if ($this->persistsFiltersInSession()) {
            session()->forget($this->getFiltersSessionKey());
        }

        $this->getFiltersForm()->fill();
    }

    /**
     * @return list<Action>
     */
    private function quickPeriodActions(): array
    {
        $today = today();
        $presets = [
            'allTime' => ['Toàn thời gian', null],
            'today' => ['Hôm nay', $today],
            'lastSevenDays' => ['7 ngày', $today->copy()->subDays(6)],
            'lastThirtyDays' => ['30 ngày', $today->copy()->subDays(29)],
            'thisQuarter' => ['Quý này', $today->copy()->startOfQuarter()],
            'thisYear' => ['Năm nay', $today->copy()->startOfYear()],
        ];

        $actions = [];

        foreach ($presets as $name => [$label, $start]) {
            $startDate = $start?->toDateString();
            $endDate = $start === null ? null : $today->toDateString();

            $actions[] = Action::make($name)
                ->label($label)
                ->size('sm')
                ->color(fn (): string => ($this->filters['startDate'] ?? null) === $startDate
                    && ($this->filters['endDate'] ?? null) === $endDate ? 'primary' : 'gray')
                ->action(function () use ($startDate, $endDate): void {
                    $this->getFiltersForm()->fill([
                        ...($this->filters ?? []),
                        'startDate' => $startDate,
                        'endDate' => $endDate,
                    ]);
                    $this->updatedFilters();
                });
        }

        return $actions;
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
