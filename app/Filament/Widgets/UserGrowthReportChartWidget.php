<?php

namespace App\Filament\Widgets;

use App\Filament\Support\HandlesChartLoadFailures;
use App\Filament\Support\UserReportDateRange;
use App\Filament\Support\UserReportMetrics;
use Carbon\CarbonInterface;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class UserGrowthReportChartWidget extends ChartWidget
{
    use HandlesChartLoadFailures;
    use InteractsWithPageFilters;

    protected ?string $heading = 'Tăng trưởng người dùng mới';

    protected ?string $description = 'Số tài khoản học viên và giảng viên đăng ký theo thời gian';

    protected ?string $maxHeight = '300px';

    protected ?string $emptyStateHeading = 'Chưa có người dùng mới trong kỳ';

    protected ?string $emptyStateDescription = 'Chọn khoảng thời gian khác để xem xu hướng đăng ký.';

    protected string $color = 'primary';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = ['xl' => 2];

    protected static bool $isLazy = true;

    public ?string $filter = 'auto';

    /**
     * @return array<string, string>
     */
    protected function getFilters(): array
    {
        return [
            'auto' => 'Tự động',
            'day' => 'Theo ngày',
            'week' => 'Theo tuần',
            'month' => 'Theo tháng',
        ];
    }

    protected function getData(): array
    {
        [$start, $end] = UserReportDateRange::fromFilters($this->pageFilters ?? []);
        $days = UserReportDateRange::days($start, $end);
        $groupBy = match (true) {
            in_array($this->filter, ['day', 'week', 'month'], true) => $this->filter,
            $days > 180 => 'month',
            $days > 45 => 'week',
            default => 'day',
        };

        $periodExpression = match ($groupBy) {
            'week' => 'YEARWEEK(created_at, 3)',
            'month' => "DATE_FORMAT(created_at, '%Y-%m')",
            default => 'DATE(created_at)',
        };

        $registrationsByPeriod = app(UserReportMetrics::class)->registrationCounts($start, $end)
            ->selectRaw("{$periodExpression} as period")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        if ($registrationsByPeriod->isEmpty()) {
            return [];
        }

        $labels = [];
        $students = [];
        $instructors = [];
        $activeStudents = [];
        $current = match ($groupBy) {
            'week' => $start->copy()->startOfWeek(CarbonInterface::MONDAY),
            'month' => $start->copy()->startOfMonth(),
            default => $start->copy(),
        };

        while ($current->lte($end)) {
            $key = match ($groupBy) {
                'week' => $current->format('oW'),
                'month' => $current->format('Y-m'),
                default => $current->format('Y-m-d'),
            };
            $labels[] = match ($groupBy) {
                'month' => $current->format('m/Y'),
                default => $current->format('d/m'),
            };
            $students[] = isset($registrationsByPeriod[$key]) ? (int) $registrationsByPeriod[$key]->students_count : 0;
            $activeStudents[] = (int) ($registrationsByPeriod->get($key)?->active_students_count ?? 0);
            $instructors[] = isset($registrationsByPeriod[$key]) ? (int) $registrationsByPeriod[$key]->instructors_count : 0;

            $current = match ($groupBy) {
                'week' => $current->addWeek(),
                'month' => $current->addMonth(),
                default => $current->addDay(),
            };
        }

        return [
            'datasets' => [
                [
                    'label' => 'Học viên',
                    'data' => $students,
                    'fill' => false,
                    'backgroundColor' => 'rgba(59, 130, 246, 0.18)',
                    'borderColor' => 'rgb(59, 130, 246)',
                    'borderWidth' => 2,
                    'pointRadius' => 3,
                    'pointHoverRadius' => 5,
                    'tension' => 0.2,
                ],
                [
                    'label' => 'Giảng viên',
                    'data' => $instructors,
                    'fill' => false,
                    'backgroundColor' => 'rgba(168, 85, 247, 0.18)',
                    'borderColor' => 'rgb(168, 85, 247)',
                    'borderWidth' => 2,
                    'pointRadius' => 3,
                    'pointHoverRadius' => 5,
                    'tension' => 0.2,
                ],
                [
                    'label' => 'Học viên mới đang hoạt động',
                    'data' => $activeStudents,
                    'borderColor' => 'rgb(13, 148, 136)',
                    'borderDash' => [5, 4],
                    'fill' => false,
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
}
