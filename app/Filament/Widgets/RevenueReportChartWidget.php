<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\RevenueReportDetails;
use App\Filament\Support\HandlesChartLoadFailures;
use App\Filament\Support\RevenueReportDateRange;
use App\Filament\Support\RevenueReportMetrics;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class RevenueReportChartWidget extends ChartWidget
{
    use HandlesChartLoadFailures;
    use InteractsWithPageFilters;

    protected ?string $heading = 'Thanh toán và điều chỉnh theo thời gian';

    protected ?string $description = 'Chọn một điểm trên biểu đồ để xem các giao dịch và khoản điều chỉnh của kỳ đó.';

    protected ?string $maxHeight = '320px';

    protected ?string $emptyStateHeading = 'Chưa có giao dịch hoặc điều chỉnh trong kỳ';

    protected ?string $emptyStateDescription = 'Chọn khoảng thời gian khác để xem báo cáo doanh thu.';

    protected string $color = 'success';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

    public ?string $filter = 'auto';

    /**
     * @return array<string, string>
     */
    protected function getFilters(): array
    {
        return [
            'auto' => 'Tự động',
            'day' => 'Theo ngày',
            'week' => 'Theo tuần',
            'month' => 'Theo tháng',
            'year' => 'Theo năm',
        ];
    }

    protected function getData(): array
    {
        [$start, $end] = RevenueReportDateRange::fromFilters($this->pageFilters ?? []);
        $grouping = match ($this->filter) {
            'day', 'week', 'month', 'year' => $this->filter,
            default => RevenueReportDateRange::grouping($start, $end),
        };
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
                [
                    'label' => 'Tổng sau điều chỉnh (₫)',
                    'data' => array_map(
                        static fn (float $payment, float $adjustment): float => $payment + $adjustment,
                        $trend['payments'],
                        $trend['adjustments'],
                    ),
                    'fill' => false,
                    'borderColor' => 'rgb(59, 130, 246)',
                    'borderWidth' => 2,
                    'borderDash' => [6, 4],
                    'pointStyle' => 'rectRot',
                    'tension' => 0.25,
                ],
                [
                    'label' => 'Hoàn tiền ngoài hệ thống (₫)',
                    'data' => $trend['refunds'],
                    'borderColor' => 'rgb(217, 119, 6)',
                    'borderWidth' => 2,
                    'pointStyle' => 'triangle',
                    'fill' => false,
                ],
            ],
            'labels' => $trend['labels'],
            'periods' => $trend['periods'],
            'detailsUrl' => RevenueReportDetails::getUrl(panel: 'admin'),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            ({
                plugins: {
                    legend: { display: true, position: 'bottom' },
                    tooltip: { mode: 'index', intersect: false },
                },
                scales: {
                    y: { beginAtZero: true, grid: { color: 'rgba(255, 255, 255, 0.08)' } },
                    x: { grid: { display: false } },
                },
                interaction: { mode: 'nearest', axis: 'x', intersect: false },
                onHover(event, points, chart) {
                    chart.canvas.style.cursor = points.length ? 'pointer' : 'default';
                },
                onClick(event, points, chart) {
                    const period = chart.data.periods[points[0]?.index];
                    if (period) {
                        const url = new URL(chart.data.detailsUrl);
                        url.searchParams.set('from', period.from);
                        url.searchParams.set('until', period.until);
                        window.location.assign(url);
                    }
                },
            })
            JS);
    }
}
