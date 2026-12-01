<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\ChartWidget;

class CourseStatsWidget extends ChartWidget
{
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
        $distribution = app(CourseReportMetrics::class)->statusDistribution();

        if (array_sum($distribution['counts']) === 0) {
            return [];
        }

        $colors = [
            'rgba(100, 116, 139, 0.8)',
            'rgba(234, 179, 8, 0.8)',
            'rgba(34, 197, 94, 0.8)',
            'rgba(249, 115, 22, 0.8)',
        ];

        return [
            'datasets' => [
                [
                    'label' => 'Số khóa học',
                    'data' => $distribution['counts'],
                    'backgroundColor' => $colors,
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
