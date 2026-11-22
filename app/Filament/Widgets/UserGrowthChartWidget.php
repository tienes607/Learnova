<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;

class UserGrowthChartWidget extends ChartWidget
{
    protected ?string $heading = 'Tăng trưởng Người dùng';

    protected static ?int $sort = 3;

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
        [$start, $end] = $this->getDateRange();

        $users = User::query()
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('role', ['student', 'instructor'])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total')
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
            $data[] = isset($users[$key]) ? (int) $users[$key]->total : 0;
            $current->addDay();
        }

        return [
            'datasets' => [
                [
                    'label' => 'Người dùng mới',
                    'data' => $data,
                    'backgroundColor' => 'rgba(59, 130, 246, 0.5)',
                    'borderColor' => 'rgb(59, 130, 246)',
                    'borderWidth' => 2,
                    'fill' => true,
                    'tension' => 0.3,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array{Carbon, Carbon}
     */
    private function getDateRange(): array
    {
        $end = Carbon::today();

        return match ($this->filter) {
            'quarter' => [Carbon::today()->subDays(89), $end],
            'year' => [Carbon::today()->subDays(364), $end],
            default => [Carbon::today()->subDays(29), $end],
        };
    }
}
