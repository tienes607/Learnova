<?php

namespace App\Filament\Widgets;

use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class RevenueReportChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Thanh toán và điều chỉnh theo thời gian';

    protected ?string $description = 'Khoản điều chỉnh được nhóm theo ngày có hiệu lực.';

    protected ?string $maxHeight = '320px';

    protected ?string $emptyStateHeading = 'Chưa có giao dịch hoặc điều chỉnh trong kỳ';

    protected ?string $emptyStateDescription = 'Chọn khoảng thời gian khác để xem báo cáo doanh thu.';

    protected string $color = 'success';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    protected function getData(): array
    {
        [$start, $end] = RevenueReportDateRange::fromFilters($this->pageFilters);
        $grouping = RevenueReportDateRange::grouping($start, $end);
        $trend = app(RevenueReportMetrics::class)->trend($start, $end, $grouping);

        if ($trend['labels'] === []) {
            return [];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Thanh toán thành công đã xác minh (₫)',
                    'data' => $trend['payments'],
                    'fill' => false,
                    'borderColor' => 'rgb(34, 197, 94)',
                    'borderWidth' => 2,
                    'pointBackgroundColor' => 'rgb(34, 197, 94)',
                    'pointRadius' => 3,
                    'pointHoverRadius' => 6,
                    'tension' => 0.25,
                ],
                [
                    'label' => 'Hoàn tiền / điều chỉnh (₫)',
                    'data' => $trend['adjustments'],
                    'fill' => false,
                    'borderColor' => 'rgb(248, 113, 113)',
                    'borderWidth' => 2,
                    'pointBackgroundColor' => 'rgb(248, 113, 113)',
                    'pointRadius' => 3,
                    'pointHoverRadius' => 6,
                    'tension' => 0.25,
                ],
            ],
            'labels' => $trend['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'bottom',
                ],
                'tooltip' => [
                    'mode' => 'index',
                    'intersect' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'grid' => [
                        'color' => 'rgba(255, 255, 255, 0.08)',
                    ],
                ],
                'x' => [
                    'grid' => [
                        'display' => false,
                    ],
                ],
            ],
            'interaction' => [
                'mode' => 'nearest',
                'axis' => 'x',
                'intersect' => false,
            ],
        ];
    }
}
