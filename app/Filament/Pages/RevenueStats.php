<?php

namespace App\Filament\Pages;

use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Widgets\CategoryRevenueWidget;
use App\Filament\Widgets\RevenueReportChartWidget;
use App\Filament\Widgets\RevenueStatsOverview;
use App\Filament\Widgets\TopRevenueCoursesWidget;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * FR-69 — Thống kê doanh thu đã xác minh và các điều chỉnh tài chính.
 */
class RevenueStats extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = '/reports/revenue';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Thống kê doanh thu';

    protected static ?string $title = 'Thống kê doanh thu';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 2;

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
            Section::make('Khoảng thời gian')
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

                            [$start, $end] = RevenueReportDateRange::fromFilters(['period' => $state]);
                            $set('startDate', $start->toDateString());
                            $set('endDate', $end->toDateString());
                        })
                        ->columnSpanFull(),
                    DatePicker::make('startDate')
                        ->label('Từ ngày')
                        ->maxDate(fn (Get $get): mixed => $get('endDate') ?: now())
                        ->validationMessages([
                            'before_or_equal' => 'Chọn khoảng thời gian hợp lệ.',
                            'date' => 'Chọn khoảng thời gian hợp lệ.',
                        ])
                        ->live()
                        ->afterStateUpdated(fn (Set $set): mixed => $set('period', null)),
                    DatePicker::make('endDate')
                        ->label('Đến ngày')
                        ->minDate(fn (Get $get): mixed => $get('startDate') ?: null)
                        ->maxDate(now())
                        ->validationMessages([
                            'after_or_equal' => 'Chọn khoảng thời gian hợp lệ.',
                            'before_or_equal' => 'Chọn khoảng thời gian hợp lệ.',
                            'date' => 'Chọn khoảng thời gian hợp lệ.',
                        ])
                        ->live()
                        ->afterStateUpdated(fn (Set $set): mixed => $set('period', null)),
                ])
                ->columns([
                    'md' => 2,
                    'xl' => 4,
                ])
                ->footerActions([
                    Action::make('clearFilters')
                        ->label('Xóa bộ lọc')
                        ->icon(Heroicon::OutlinedXMark)
                        ->color('gray')
                        ->size('sm')
                        ->disabled(fn (): bool => ! filled($this->filters['startDate'] ?? null)
                            && ! filled($this->filters['endDate'] ?? null)
                            && ($this->filters['period'] ?? '30_days') === '30_days')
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

    public function getSubheading(): string|Htmlable|null
    {
        if (! filled($this->filters['startDate'] ?? null) && ! filled($this->filters['endDate'] ?? null)) {
            return 'Áp dụng bộ lọc 30 ngày gần nhất. Số liệu chỉ tính giao dịch đã xác minh.';
        }

        return 'Tách riêng thanh toán thành công và điều chỉnh theo ngày hiệu lực để đối soát.';
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            RevenueStatsOverview::class,
            RevenueReportChartWidget::class,
            TopRevenueCoursesWidget::class,
            CategoryRevenueWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
