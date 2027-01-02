<?php

namespace App\Filament\Pages;

use App\Filament\Support\HasQuickReportPeriods;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Widgets\BusinessPerformanceOverview;
use App\Filament\Widgets\CategoryRevenueWidget;
use App\Filament\Widgets\CheckoutFunnelWidget;
use App\Filament\Widgets\RevenueReportChartWidget;
use App\Filament\Widgets\RevenueStatsOverview;
use App\Filament\Widgets\TopRevenueCoursesWidget;
use Filament\Pages\Dashboard;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * FR-69 — Thống kê doanh thu đã xác minh và các điều chỉnh tài chính.
 */
class RevenueStats extends Dashboard
{
    use HasQuickReportPeriods {
        mountHasFilters as protected loadReportFilters;
        updatedFilters as protected persistReportFilters;
    }

    /** @var array<string, mixed> */
    #[Locked]
    public array $appliedFilters = [];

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

    public function mountHasFilters(): void
    {
        $key = $this->getFiltersSessionKey();
        $saved = session()->get($key) ?? [];
        $requested = $this->filters ?: $saved;
        $this->normalizeTableFilterValuesFromQueryString($requested);

        $field = RevenueReportDateRange::invalidField($requested);
        if ($field !== null) {
            $this->filters = null;
            if (RevenueReportDateRange::invalidField($saved)) {
                session()->forget($key);
            }
        }

        $this->loadReportFilters();
        $this->appliedFilters = $this->filters ?? [];
        if ($field !== null) {
            $this->addError("filters.{$field}", RevenueReportDateRange::INVALID_RANGE);
        }
    }

    public function updatedFilters(): void
    {
        $this->resetValidation(['filters.startDate', 'filters.endDate']);
        if ($field = RevenueReportDateRange::invalidField($this->filters ?? [])) {
            $this->getFiltersForm()->fill($this->appliedFilters);
            $this->addError("filters.{$field}", RevenueReportDateRange::INVALID_RANGE);
        } else {
            $this->appliedFilters = $this->filters ?? [];
        }

        $this->persistReportFilters();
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
            BusinessPerformanceOverview::class,
            CheckoutFunnelWidget::class,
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
