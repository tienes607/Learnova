<?php

namespace App\Filament\Widgets;

use App\Models\Payment;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class RevenueChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Thống kê Doanh thu';

    protected string $color = 'success';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = true;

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
        $orderStatus = $this->pageFilters['orderStatus'] ?? null;
        $categoryId = $this->pageFilters['categoryId'] ?? null;

        $periodExpression = match ($groupBy) {
            'week' => 'YEARWEEK(succeeded_at, 3)',
            'month' => "DATE_FORMAT(succeeded_at, '%Y-%m')",
            default => 'DATE(succeeded_at)',
        };

        $payments = Payment::query()
            ->where('status', 'succeeded')
            ->whereNotNull('verified_at')
            ->whereBetween('succeeded_at', [$start, $end])
            ->when(filled($orderStatus), fn ($query) => $query->whereHas(
                'order',
                fn ($orderQuery) => $orderQuery->where('status', $orderStatus),
            ))
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'order.course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ))
            ->selectRaw("{$periodExpression} as period, SUM(amount) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $prevStart = $start->copy()->subYear();
        $prevEnd = $end->copy()->subYear();

        $previousPayments = Payment::query()
            ->where('status', 'succeeded')
            ->whereNotNull('verified_at')
            ->whereBetween('succeeded_at', [$prevStart, $prevEnd])
            ->selectRaw("{$periodExpression} as period, SUM(amount) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $labels = [];
        $revenueAmounts = [];
        $previousRevenueAmounts = [];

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
            $prevCurrent = $current->copy()->subYear();
            $prevKey = match ($groupBy) {
                'week' => (string) $prevCurrent->format('oW'),
                'month' => $prevCurrent->format('Y-m'),
                default => $prevCurrent->format('Y-m-d'),
            };
            $labels[] = match ($groupBy) {
                'week' => $current->format('d/m'),
                'month' => $current->format('m/Y'),
                default => $current->format('d/m'),
            };
            $revenueAmounts[] = isset($payments[$key]) ? (float) $payments[$key]->total : 0;
            $previousRevenueAmounts[] = isset($previousPayments[$prevKey]) ? (float) $previousPayments[$prevKey]->total : 0;
            $current = match ($groupBy) {
                'week' => $current->addWeek(),
                'month' => $current->addMonth(),
                default => $current->addDay(),
            };
        }

        return [
            'datasets' => [
                [
                    'label' => 'Thanh toán đã xác minh (₫)',
                    'data' => $revenueAmounts,
                    'fill' => 'origin',
                    'backgroundColor' => 'rgba(34, 197, 94, 0.15)',
                    'borderColor' => 'rgb(34, 197, 94)',
                    'borderWidth' => 2,
                    'pointBackgroundColor' => 'rgb(34, 197, 94)',
                    'pointRadius' => 3,
                    'pointHoverRadius' => 6,
                    'tension' => 0.4,
                ],
                [
                    'label' => $this->filter === 'year' ? '12 tháng trước (₫)' : 'Cùng kỳ năm trước (₫)',
                    'data' => $previousRevenueAmounts,
                    'fill' => false,
                    'borderColor' => 'rgb(148, 163, 184)',
                    'borderWidth' => 2,
                    'borderDash' => [5, 5],
                    'pointBackgroundColor' => 'rgb(148, 163, 184)',
                    'pointRadius' => 3,
                    'pointHoverRadius' => 6,
                    'tension' => 0.4,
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
                ],
                'tooltip' => [
                    'mode' => 'index',
                    'intersect' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'grid' => [
                        'color' => 'rgba(255,255,255,0.05)',
                    ],
                    'ticks' => [
                        'callback' => null, // kept as null; JS formatting handled by Chart.js
                    ],
                ],
                'x' => [
                    'grid' => [
                        'display' => false,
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
     * @return array{Carbon, Carbon, string}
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
            'quarter' => [Carbon::today()->subDays(89)->startOfDay(), $end, 'week'],
            'year' => [Carbon::today()->subDays(364)->startOfDay(), $end, 'month'],
            default => [Carbon::today()->subDays(29)->startOfDay(), $end, 'day'],
        };
    }
}
