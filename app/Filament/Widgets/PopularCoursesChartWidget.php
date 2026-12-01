<?php

namespace App\Filament\Widgets;

use App\Filament\Support\EnrollmentCourseMetrics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class PopularCoursesChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Khóa học được quan tâm nhất';

    protected ?string $description = 'Top 5 khóa học có nhiều lượt ghi danh trong kỳ';

    protected ?string $maxHeight = '320px';

    protected ?string $emptyStateHeading = 'Chưa có lượt ghi danh';

    protected ?string $emptyStateDescription = 'Thử chọn khoảng thời gian khác để xem khóa học nổi bật.';

    protected string $color = 'info';

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    protected function getData(): array
    {
        $courses = EnrollmentCourseMetrics::query($this->pageFilters)
            ->select('courses.title', 'enrollment_totals.enrollments_count')
            ->orderByDesc('enrollments_count')
            ->orderBy('courses.title')
            ->limit(5)
            ->get();

        if ($courses->isEmpty()) {
            return [];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Lượt ghi danh',
                    'data' => $courses->pluck('enrollments_count')->map(fn (mixed $count): int => (int) $count)->all(),
                    'backgroundColor' => 'rgba(139, 92, 246, 0.72)',
                    'borderColor' => 'rgb(139, 92, 246)',
                    'borderWidth' => 1,
                    'borderRadius' => 6,
                    'maxBarThickness' => 28,
                ],
            ],
            'labels' => $courses->pluck('title')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
                'tooltip' => [
                    'intersect' => false,
                ],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
                'y' => [
                    'grid' => [
                        'display' => false,
                    ],
                ],
            ],
        ];
    }
}
