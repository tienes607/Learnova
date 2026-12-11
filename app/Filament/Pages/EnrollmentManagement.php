<?php

namespace App\Filament\Pages;

use App\Filament\Support\EnrollmentReportDateRange;
use App\Filament\Widgets\EnrollmentCategoryDistributionWidget;
use App\Filament\Widgets\EnrollmentChartWidget;
use App\Filament\Widgets\EnrollmentCoursesTableWidget;
use App\Filament\Widgets\EnrollmentStatsOverview;
use App\Filament\Widgets\PopularCoursesChartWidget;
use App\Models\Category;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
    use HasFiltersForm;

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

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->compact()
                ->schema([
                    ToggleButtons::make('period')
                        ->label('Khoảng nhanh')
                        ->options([
                            '7_days' => '7 ngày',
                            '30_days' => '30 ngày',
                            '3_months' => '3 tháng',
                            '12_months' => '12 tháng',
                        ])
                        ->default('30_days')
                        ->inline()
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                            if (! in_array($state, ['7_days', '30_days', '3_months', '12_months'], true)) {
                                return;
                            }

                            [$start, $end] = EnrollmentReportDateRange::fromFilters(['period' => $state]);
                            $set('startDate', $start->toDateString());
                            $set('endDate', $end->toDateString());
                        })
                        ->columnSpan(['md' => 2]),
                    Select::make('categoryId')
                        ->label('Danh mục')
                        ->placeholder('Tất cả danh mục')
                        ->options(fn (): array => Category::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->live()
                        ->columnSpan(['md' => 2, 'lg' => 1]),
                    DatePicker::make('startDate')
                        ->label('Từ ngày')
                        ->maxDate(fn (Get $get): mixed => $get('endDate') ?: now())
                        ->live()
                        ->afterStateUpdated(fn (Set $set): mixed => $set('period', null)),
                    DatePicker::make('endDate')
                        ->label('Đến ngày')
                        ->minDate(fn (Get $get): mixed => $get('startDate') ?: null)
                        ->maxDate(now())
                        ->live()
                        ->afterStateUpdated(fn (Set $set): mixed => $set('period', null)),
                    Actions::make([
                        Action::make('clearFilters')
                            ->label('Xóa bộ lọc')
                            ->color('gray')
                            ->size('sm')
                            ->disabled(fn (): bool => ! filled($this->filters['startDate'] ?? null)
                                && ! filled($this->filters['endDate'] ?? null)
                                && ! filled($this->filters['categoryId'] ?? null))
                            ->action(fn () => $this->clearFilters()),
                    ])
                        ->alignEnd()
                        ->verticallyAlignEnd()
                        ->columnSpan(['md' => 2, 'lg' => 1]),
                ])
                ->columns([
                    'md' => 2,
                    'lg' => 3,
                ])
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

    public function getSubheading(): string|Htmlable|null
    {
        if (! filled($this->filters['startDate'] ?? null)
            && ! filled($this->filters['endDate'] ?? null)
            && in_array($this->filters['period'] ?? null, [null, '30_days'], true)) {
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
