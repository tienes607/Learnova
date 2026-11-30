<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\ChartWidget;

class CourseCategoryDistributionWidget extends ChartWidget
{
    protected ?string $heading = 'Số khóa học theo danh mục';

    protected ?string $description = 'Phân bổ theo danh mục chính của khóa học.';

    protected ?string $maxHeight = '300px';

    protected ?string $emptyStateHeading = 'Dữ liệu khóa học trống.';

    protected ?string $emptyStateDescription = 'Chưa có khóa học để tổng hợp.';

    protected string $color = 'info';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    protected function getData(): array
    {
        $distribution = app(CourseReportMetrics::class)->categoryDistribution();

        if ($distribution['labels'] === []) {
            return [];
        }

        $colors = [
            'rgba(59, 130, 246, 0.8)',
            'rgba(168, 85, 247, 0.8)',
            'rgba(34, 197, 94, 0.8)',
            'rgba(249, 115, 22, 0.8)',
            'rgba(239, 68, 68, 0.8)',
            'rgba(234, 179, 8, 0.8)',
            'rgba(20, 184, 166, 0.8)',
            'rgba(236, 72, 153, 0.8)',
        ];
        $backgroundColors = array_map(
            static fn (int $index): string => $colors[$index % count($colors)],
            array_keys($distribution['labels']),
        );

        return [
            'datasets' => [
                [
                    'label' => 'Số khóa học',
                    'data' => $distribution['counts'],
                    'backgroundColor' => $backgroundColors,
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
}
