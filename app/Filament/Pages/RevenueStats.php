<?php

namespace App\Filament\Pages;

use App\Filament\Support\HasQuickReportPeriods;
use App\Filament\Widgets\CategoryRevenueWidget;
use App\Filament\Widgets\RevenueReportChartWidget;
use App\Filament\Widgets\RevenueStatsOverview;
use App\Filament\Widgets\TopRevenueCoursesWidget;
use Filament\Pages\Dashboard;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * FR-69 — Thống kê doanh thu đã xác minh và các điều chỉnh tài chính.
 */
class RevenueStats extends Dashboard
{
    use HasQuickReportPeriods;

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
            $this->reportFiltersSection(defaultPeriod: 'lastThirtyDays'),
        ]);
    }

    public function getSubheading(): string|Htmlable|null
    {
        if ($this->usesDefaultThirtyDays()) {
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
