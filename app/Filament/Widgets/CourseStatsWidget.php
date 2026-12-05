<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class CourseStatsWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.course-status-distribution';

    protected ?string $heading = 'Số khóa học theo trạng thái';

    protected ?string $description = 'Khóa học có yêu cầu duyệt đang chờ được tính vào Chờ duyệt.';

    protected ?string $emptyStateHeading = 'Dữ liệu khóa học trống.';

    protected ?string $emptyStateDescription = 'Chưa có khóa học để tổng hợp.';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    protected function getData(): array
    {
        $distribution = app(CourseReportMetrics::class)->statusDistribution($this->pageFilters);

        if (array_sum($distribution['counts']) === 0) {
            return [];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Số khóa học',
                    'data' => $distribution['counts'],
                    'backgroundColor' => CourseReportMetrics::STATUS_COLORS,
                    'borderWidth' => 1,
                ],
            ],
            'labels' => $distribution['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    /**
     * @return list<array{label: string, count: int, percentage: float, color: string}>
     */
    protected function getLegendItems(): array
    {
        $data = $this->getCachedData();
        $dataset = $data['datasets'][0] ?? [];
        $counts = $dataset['data'] ?? [];
        $total = array_sum($counts);

        return array_map(
            static fn (string $label, int $count, string $color): array => [
                'label' => $label,
                'count' => $count,
                'percentage' => $count / $total * 100,
                'color' => $color,
            ],
            $data['labels'] ?? [],
            $counts,
            $dataset['backgroundColor'] ?? [],
        );
    }
}
