<?php

namespace App\Filament\Widgets;

use App\Models\Enrollment;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class EnrollmentChartWidget extends ChartWidget
{
    protected ?string $heading = 'Thống kê Lượt Ghi danh';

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
        [$start, $groupBy] = $this->getDateRange();
        $end = now();
        $periodExpression = match ($groupBy) {
            'week' => 'YEARWEEK(enrolled_at, 3)',
            'month' => "DATE_FORMAT(enrolled_at, '%Y-%m')",
            default => 'DATE(enrolled_at)',
        };

        $enrollmentsByDate = Enrollment::query()
            ->whereBetween('enrolled_at', [$start, $end])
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
                    'backgroundColor' => 'rgba(168, 85, 247, 0.5)',
                    'borderColor' => 'rgb(168, 85, 247)',
                    'borderWidth' => 2,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array{0: Carbon, 1: string}
     */
    private function getDateRange(): array
    {
        return match ($this->filter) {
            'quarter' => [now()->subDays(89)->startOfDay(), 'week'],
            'year' => [now()->subDays(364)->startOfDay(), 'month'],
            default => [now()->subDays(29)->startOfDay(), 'day'],
        };
    }
}
