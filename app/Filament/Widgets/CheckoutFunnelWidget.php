<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RevenueStats;
use App\Filament\Support\HandlesChartLoadFailures;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class CheckoutFunnelWidget extends ChartWidget
{
    use HandlesChartLoadFailures;
    use InteractsWithPageFilters;

    protected ?string $heading = 'Hành trình thanh toán';

    protected ?string $description = 'Mỗi đơn tạo trong kỳ được đếm một lần ở mỗi bước. Mở VNPAY tính theo lần tạo phiên, cấp quyền tính theo giao dịch đã chốt.';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected ?string $maxHeight = '240px';

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return RevenueStats::canAccess();
    }

    public function boot(): void
    {
        abort_unless(static::canView(), 403);
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }

    protected function getData(): array
    {
        $counts = app(RevenueReportMetrics::class)->checkoutFunnel(...RevenueReportDateRange::fromFilters($this->pageFilters ?? []));

        return [
            'labels' => ['Tạo đơn', 'Mở VNPAY', 'Thanh toán thành công', 'Đã cấp quyền học'],
            'datasets' => [[
                'label' => 'Số đơn',
                'data' => [$counts['orders'], $counts['started'], $counts['paid'], $counts['granted']],
                'backgroundColor' => ['#64748b', '#2563eb', '#0d9488', '#15803d'],
                'borderRadius' => 5,
            ]],
        ];
    }
}
