<?php

namespace App\Filament\Widgets;

use App\Models\Enrollment;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class EnrollmentChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Thống kê Lượt Ghi danh';

    protected ?string $description = 'Xu hướng ghi danh theo thời gian';

    protected ?string $maxHeight = '300px';

    protected string $color = 'primary';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = true;

    // Mặc định 30 ngày theo FR-72 error state
    public ?string $filter = 'month';

    protected function getFilters(): ?array
    {
        return [
            'month' => '30 ngày',
            'quarter' => '3 tháng',
            'year' => '12 tháng',
        ];
    }

    protected function getData(): array
    {
        [$start, $end, $groupBy] = $this->getDateRange();
        $categoryId = $this->pageFilters['categoryId'] ?? null;

        $periodExpression = match ($groupBy) {
            'week' => 'YEARWEEK(enrolled_at, 3)',
            'month' => "DATE_FORMAT(enrolled_at, '%Y-%m')",
            default => 'DATE(enrolled_at)',
        };

        $enrollmentsByDate = Enrollment::query()
            ->whereBetween('enrolled_at', [$start, $end])
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ))
            ->selectRaw("{$periodExpression} as period, COUNT(*) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $labels = [];
        $data = [];
        $current = match ($groupBy) {
            'week' => $start->copy()->startOfWeek(),
            'month' => $start->copy()->startOfMonth(),
            default => $start->copy(),
        };

        while ($current->lte($end)) {
            $key = match ($groupBy) {
                'week' => (string) $current->format('oW'),
                'month' => $current->format('Y-m'),
                default => $current->format('Y-m-d'),
            };
            $labels[] = match ($groupBy) {
                'month' => $current->format('m/Y'),
                default => $current->format('d/m'),
            };
            $data[] = isset($enrollmentsByDate[$key]) ? (int) $enrollmentsByDate[$key]->total : 0;

            $current = match ($groupBy) {
                'week' => $current->addWeek(),
                'month' => $current->addMonth(),
                default => $current->addDay(),
            };
        }

        return [
            'datasets' => [
                [
                    'label' => 'Lượt ghi danh',
                    'data' => $data,
                    'fill' => 'origin',
                    'backgroundColor' => 'rgba(139, 92, 246, 0.18)',
                    'borderColor' => 'rgb(139, 92, 246)',
                    'borderWidth' => 2,
                    'pointBackgroundColor' => 'rgb(139, 92, 246)',
                    'pointBorderColor' => 'rgb(139, 92, 246)',
                    'pointBorderWidth' => 0,
                    'pointRadius' => 3.5,
                    'pointHoverRadius' => 5.5,
                    'tension' => 0,
                ],
            ],
            'labels' => $labels,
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
                    'labels' => [
                        'boxWidth' => 12,
                        'boxHeight' => 12,
                        'useBorderRadius' => true,
                        'borderRadius' => 3,
                        'padding' => 16,
                    ],
                ],
                'tooltip' => [
                    'mode' => 'index',
                    'intersect' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'border' => [
                        'display' => false,
                    ],
                    'grid' => [
                        'color' => 'rgba(255, 255, 255, 0.08)',
                    ],
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
                'x' => [
                    'border' => [
                        'display' => false,
                    ],
                    'grid' => [
                        'display' => false,
                    ],
                    'ticks' => [
                        'maxRotation' => 0,
                        'autoSkip' => true,
                        'maxTicksLimit' => 12,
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

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function getDateRange(): array
    {
        $startDate = $this->pageFilters['startDate'] ?? null;
        $endDate = $this->pageFilters['endDate'] ?? null;

        if (filled($startDate) || filled($endDate)) {
            $end = filled($endDate) ? Carbon::parse((string) $endDate)->endOfDay() : Carbon::now();
            $start = filled($startDate)
                ? Carbon::parse((string) $startDate)->startOfDay()
                : $end->copy()->subDays(29)->startOfDay();
            $days = $start->diffInDays($end);

            $groupBy = match (true) {
                $days > 180 => 'month',
                $days > 45 => 'week',
                default => 'day',
            };

            return [$start, $end, $groupBy];
        }

        $end = Carbon::now();

        return match ($this->filter) {
            'quarter' => [now()->subDays(89)->startOfDay(), $end, 'week'],
            'year' => [now()->subDays(364)->startOfDay(), $end, 'month'],
            default => [now()->subDays(29)->startOfDay(), $end, 'day'],
        };
    }
}
