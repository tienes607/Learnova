<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class CourseCategoryStatusChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'So sánh trạng thái giữa các danh mục';

    protected ?string $description = 'Tối đa 8 danh mục có nhiều khóa học nhất. Mỗi thanh thể hiện tổng số khóa và cơ cấu trạng thái.';

    protected ?string $emptyStateHeading = 'Dữ liệu khóa học trống.';

    protected ?string $maxHeight = '320px';

    protected static ?int $sort = 4;

    protected ?array $options = [
        'indexAxis' => 'y',
        'scales' => [
            'x' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            'y' => ['stacked' => true],
        ],
        'plugins' => ['legend' => ['position' => 'bottom']],
    ];

    protected function getData(): array
    {
        $categories = app(CourseReportMetrics::class)->categoryStatusBreakdown($this->pageFilters, limit: 8);

        if ($categories === []) {
            return [];
        }

        $statuses = array_column($categories, 'statuses');
        $datasets = [];
        foreach (array_keys($statuses[0]) as $index => $label) {
            $datasets[] = [
                'label' => $label,
                'data' => array_column($statuses, $label),
                'backgroundColor' => CourseReportMetrics::STATUS_COLORS[$index],
            ];
        }

        return ['labels' => array_column($categories, 'label'), 'datasets' => $datasets];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
