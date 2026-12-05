<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class CourseCreationChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Khóa học mới theo tháng';

    protected ?string $description = 'Số khóa học hiện còn trong hệ thống, theo tháng tạo trong 12 tháng gần nhất.';

    protected ?string $emptyStateHeading = 'Chưa có khóa học mới trong 12 tháng gần nhất.';

    protected ?string $maxHeight = '320px';

    protected static ?int $sort = 3;

    protected ?array $options = [
        'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        'plugins' => ['legend' => ['display' => false]],
    ];

    protected function getData(): array
    {
        $trend = app(CourseReportMetrics::class)->monthlyCreations($this->pageFilters);

        if (array_sum($trend['counts']) === 0) {
            return [];
        }

        return [
            'labels' => $trend['labels'],
            'datasets' => [[
                'label' => 'Khóa học mới',
                'data' => $trend['counts'],
                'borderWidth' => 2,
            ]],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
