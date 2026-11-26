<?php

namespace App\Filament\Widgets;

use App\Models\Payment;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class RevenueChartWidget extends ChartWidget
{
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
        $periodExpression = match ($groupBy) {
            'week' => 'YEARWEEK(succeeded_at, 3)',
            'month' => "DATE_FORMAT(succeeded_at, '%Y-%m')",
            default => 'DATE(succeeded_at)',
        };

        $payments = Payment::query()
            ->where('status', 'succeeded')
            ->whereNotNull('verified_at')
            ->whereBetween('succeeded_at', [$start, $end])
            ->selectRaw("{$periodExpression} as period, SUM(amount) as total")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');

        $labels = [];
        $revenueAmounts = [];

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
                'week' => $current->format('d/m'),
                'month' => $current->format('m/Y'),
                default => $current->format('d/m'),
            };
            $revenueAmounts[] = isset($payments[$key]) ? (float) $payments[$key]->total : 0;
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
                    'backgroundColor' => 'rgba(34, 197, 94, 0.5)',
                    'borderColor' => 'rgb(34, 197, 94)',
                    'borderWidth' => 1,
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
     * @return array{Carbon, Carbon, string}
     */
    private function getDateRange(): array
    {
        $end = Carbon::now();

        return match ($this->filter) {
            'quarter' => [Carbon::today()->subDays(89)->startOfDay(), $end, 'week'],
            'year' => [Carbon::today()->subDays(364)->startOfDay(), $end, 'month'],
            default => [Carbon::today()->subDays(29)->startOfDay(), $end, 'day'],
        };
    }
}
