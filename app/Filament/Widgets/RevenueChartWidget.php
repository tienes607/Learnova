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

        $payments = Payment::query()
            ->where('status', 'succeeded')
            ->whereBetween('succeeded_at', [$start, $end])
            ->selectRaw('DATE(succeeded_at) as date, SUM(amount) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $labels = [];
        $data = [];

        $current = $start->copy();

        while ($current->lte($end)) {
            $key = $current->format('Y-m-d');
            $labels[] = $current->format('d/m');
            $data[] = isset($payments[$key]) ? (float) $payments[$key]->total : 0;
            $current->addDay();
        }

        return [
            'datasets' => [
                [
                    'label' => 'Doanh thu (₫)',
                    'data' => $data,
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
        $end = Carbon::today();

        return match ($this->filter) {
            'quarter' => [Carbon::today()->subDays(89), $end, 'week'],
            'year' => [Carbon::today()->subDays(364), $end, 'month'],
            default => [Carbon::today()->subDays(29), $end, 'day'],
        };
    }
}
