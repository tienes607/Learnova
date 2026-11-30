<?php

namespace App\Filament\Widgets;

use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RevenueStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Tổng quan doanh thu';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        [$start, $end] = RevenueReportDateRange::fromFilters($this->pageFilters);
        $totals = app(RevenueReportMetrics::class)->summary($start, $end);

        return [
            Stat::make('Thanh toán thành công đã xác minh', $this->formatMoney($totals['payment_total']))
                ->description('Tổng tiền của '.$totals['payment_count'].' giao dịch đã quyết toán')
                ->descriptionIcon('heroicon-m-banknotes')
                ->descriptionColor('success')
                ->color('success'),
            Stat::make('Hoàn tiền / điều chỉnh', $this->formatMoney($totals['adjustment_total']))
                ->description('Cộng các điều chỉnh đã duyệt theo ngày hiệu lực')
                ->descriptionIcon('heroicon-m-arrow-uturn-left')
                ->descriptionColor($totals['adjustment_total'] < 0 ? 'danger' : 'gray')
                ->color($totals['adjustment_total'] < 0 ? 'danger' : 'gray'),
            Stat::make('Tổng sau điều chỉnh trong kỳ', $this->formatMoney($totals['adjusted_total']))
                ->description('Thanh toán xác minh cộng điều chỉnh có hiệu lực trong kỳ')
                ->descriptionIcon('heroicon-m-calculator')
                ->color('primary'),
            Stat::make('Giao dịch thành công', number_format($totals['payment_count'], 0, ',', '.'))
                ->description('Chỉ tính giao dịch đã xác minh và được chọn quyết toán')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('info'),
        ];
    }

    private function formatMoney(float $amount): string
    {
        return number_format($amount, 0, ',', '.').' ₫';
    }
}
