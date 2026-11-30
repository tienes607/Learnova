<?php

namespace App\Filament\Widgets;

use App\Models\Enrollment;
use Carbon\Carbon;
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

    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    protected function getData(): array
    {
        [$start, $end] = $this->getDateRange();

        $courses = Enrollment::query()
            ->join('courses', 'enrollments.course_id', '=', 'courses.id')
            ->whereNull('courses.deleted_at')
            ->whereBetween('enrollments.enrolled_at', [$start, $end])
            ->when(filled($this->pageFilters['categoryId'] ?? null), fn ($query) => $query->where('courses.category_id', $this->pageFilters['categoryId']))
            ->selectRaw('courses.id, courses.title, COUNT(enrollments.id) as enrollments_count')
            ->groupBy('courses.id', 'courses.title')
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

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function getDateRange(): array
    {
        $end = filled($this->pageFilters['endDate'] ?? null)
            ? Carbon::parse((string) $this->pageFilters['endDate'])->endOfDay()
            : Carbon::now();
        $start = filled($this->pageFilters['startDate'] ?? null)
            ? Carbon::parse((string) $this->pageFilters['startDate'])->startOfDay()
            : $end->copy()->subDays(29)->startOfDay();

        return [$start, $end];
    }
}
