<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RevenueReportDetails;
use App\Filament\Support\HandlesStatsLoadFailures;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RevenueStatsOverview extends StatsOverviewWidget
{
    use HandlesStatsLoadFailures;
    use InteractsWithPageFilters;

    protected ?string $heading = 'Tổng quan doanh thu';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected int|array|null $columns = ['md' => 2, 'xl' => 4];

    protected static bool $isLazy = true;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        [$start, $end] = RevenueReportDateRange::fromFilters($this->pageFilters ?? []);
        $totals = app(RevenueReportMetrics::class)->summary($start, $end);
        $period = ['from' => $start->toDateString(), 'until' => $end->format('Y-m-d H:i:s.u')];
        $paymentsUrl = RevenueReportDetails::getUrl([...$period, 'type' => 'payments'], panel: 'admin');

        return [
            Stat::make('Thanh toán thành công đã xác minh', $this->formatMoney($totals['payment_total']))
                ->url($paymentsUrl)
                ->description('Xem '.$totals['payment_count'].' giao dịch đã quyết toán')
                ->descriptionIcon('heroicon-m-banknotes')
                ->descriptionColor('success')
                ->color('success'),
            Stat::make('Hoàn tiền / điều chỉnh', $this->formatMoney($totals['adjustment_total']))
                ->url(RevenueReportDetails::getUrl([...$period, 'type' => 'adjustments'], panel: 'admin'))
                ->description('Xem các khoản điều chỉnh theo ngày hiệu lực')
                ->descriptionIcon('heroicon-m-arrow-uturn-left')
                ->descriptionColor($totals['adjustment_total'] < 0 ? 'danger' : 'gray')
                ->color($totals['adjustment_total'] < 0 ? 'danger' : 'gray'),
            Stat::make('Tổng sau điều chỉnh trong kỳ', $this->formatMoney($totals['adjusted_total']))
                ->url(RevenueReportDetails::getUrl($period, panel: 'admin'))
                ->description('Xem thanh toán và điều chỉnh trong kỳ')
                ->descriptionIcon('heroicon-m-calculator')
                ->color('primary'),
            Stat::make('Giao dịch thành công', number_format($totals['payment_count'], 0, ',', '.'))
                ->url($paymentsUrl)
                ->description('Xem danh sách giao dịch đã xác minh')
                ->descriptionIcon('heroicon-m-check-badge')
                ->color('info'),
            Stat::make('Giá trị giao dịch trung bình', $this->formatMoney($totals['average_payment']))
                ->description('Tính trên giao dịch đã xác minh, trước điều chỉnh'),
            Stat::make('Người mua', number_format($totals['buyer_count'], 0, ',', '.'))
                ->description('Số người đã thanh toán trong kỳ'),
            Stat::make('Khóa học bán được', number_format($totals['course_count'], 0, ',', '.'))
                ->description('Số khóa học có ít nhất một giao dịch'),
            Stat::make('Giảng viên có doanh số', number_format($totals['instructor_count'], 0, ',', '.'))
                ->description('Số giảng viên có khóa học bán được'),
            Stat::make('Hoàn tiền ngoài hệ thống', $this->formatMoney($totals['external_refund_total']))
                ->url(RevenueReportDetails::getUrl([...$period, 'type' => 'refunds'], panel: 'admin'))
                ->description('Theo ngày đối soát. Các khoản này chưa từng được tính vào doanh thu.')
                ->color('warning'),
        ];
    }

    private function formatMoney(float $amount): string
    {
        return number_format($amount, 0, ',', '.').' ₫';
    }
}
