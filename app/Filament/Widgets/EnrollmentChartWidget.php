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
        [$start, $labelFormat] = $this->getDateRange();

        $enrollments = Enrollment::query()
            ->whereBetween('created_at', [$start, now()])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $labels = [];
        $data = [];
        $current = $start->copy();

        while ($current->lte(now())) {
            $key = $current->format('Y-m-d');
            $labels[] = $current->format($labelFormat);
            $data[] = isset($enrollments[$key]) ? (int) $enrollments[$key]->total : 0;

            if ($this->filter === 'year') {
                $current->addMonth();
            } else {
                $current->addDay();
            }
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
            'quarter' => [now()->subDays(90)->startOfDay(), 'd/m'],
            'year' => [now()->subYear()->startOfMonth(), 'm/Y'],
            default => [now()->subDays(30)->startOfDay(), 'd/m'],
        };
    }
}
