<?php

namespace App\Filament\Pages;

use App\Filament\Support\HasQuickReportPeriods;
use App\Filament\Widgets\UserGrowthReportChartWidget;
use App\Filament\Widgets\UserRoleDistributionWidget;
use App\Filament\Widgets\UserStatsOverview;
use Filament\Pages\Dashboard;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class UserStats extends Dashboard
{
    use HasQuickReportPeriods;

    protected static string $routePath = '/reports/users';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Thống kê người dùng';

    protected static ?string $title = 'Thống kê người dùng';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static ?int $navigationSort = 3;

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
            return 'Áp dụng bộ lọc 30 ngày gần nhất. Chỉ tính học viên và giảng viên.';
        }

        return 'Thống kê học viên và giảng viên đăng ký trong khoảng thời gian đã chọn.';
    }

    /**
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            UserStatsOverview::class,
            UserGrowthReportChartWidget::class,
            UserRoleDistributionWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return [
            'default' => 1,
            'xl' => 3,
        ];
    }
}
