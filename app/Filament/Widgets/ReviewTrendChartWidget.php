<?php

namespace App\Filament\Widgets;

use App\Filament\Support\ReportDateRange;
use App\Filament\Support\ReviewReportFilters;
use App\Services\ReviewStatsMetrics;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\HtmlString;

class ReviewTrendChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Lượt đánh giá theo thời gian';

    protected ?string $emptyStateHeading = 'Chưa có đánh giá trong khoảng thời gian này.';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 7;

    protected ?array $options = [
        'plugins' => ['legend' => ['display' => false]],
        'scales' => [
            'x' => ['ticks' => ['maxRotation' => 0, 'maxTicksLimit' => 12]],
            'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]],
        ],
    ];

    public function getDescription(): string|HtmlString
    {
        [$start, $end] = $this->getTrendFilters();

        if ($start->gt($end)) {
            return 'Ngày bắt đầu phải trước hoặc trùng ngày kết thúc.';
        }

        $range = $start->format('d/m/Y').' – '.$end->format('d/m/Y');
        $data = $this->getCachedData();

        if ($data === []) {
            return $range;
        }

        $details = implode('. ', array_map(
            static fn (string $label, int $count): string => $label.' có '.$count.' lượt đánh giá',
            $data['labels'],
            $data['datasets'][0]['data'],
        ));

        return new HtmlString(e($range).'<span class="sr-only">. '.e($details).'</span>');
    }

    protected function getData(): array
    {
        $series = app(ReviewStatsMetrics::class)->trend(...$this->getTrendFilters());

        if ($series === []) {
            return [];
        }

        return [
            'labels' => array_column($series, 'label'),
            'datasets' => [
                [
                    'label' => 'Lượt đánh giá',
                    'data' => array_column($series, 'count'),
                    'borderRadius' => 3,
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: int|string|null}
     */
    private function getTrendFilters(): array
    {
        [$start, $end, $categoryId] = ReviewReportFilters::fromFilters($this->pageFilters);
        $end ??= today()->endOfDay();

        if (ReportDateRange::isAllTime($this->pageFilters)) {
            $first = once(fn (): ?string => app(ReviewStatsMetrics::class)->firstReviewDate($categoryId));
            $start = Carbon::parse($first ?? $end)->startOfDay();
        }

        $start ??= $end->copy()->subDays(29)->startOfDay();

        return [$start, $end, $categoryId];
    }
}
