<?php

namespace App\Filament\Widgets;

use App\Filament\Support\HandlesChartLoadFailures;
use App\Filament\Support\UserReportDateRange;
use App\Filament\Support\UserReportMetrics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class UserRoleDistributionWidget extends ChartWidget
{
    use HandlesChartLoadFailures;
    use InteractsWithPageFilters;

    protected ?string $heading = 'Phân bố người dùng mới theo vai trò';

    protected ?string $emptyStateHeading = 'Chưa có người dùng mới trong kỳ';

    protected ?string $maxHeight = '300px';

    protected static ?int $sort = 3;

    protected ?array $options = ['plugins' => ['legend' => ['position' => 'bottom']]];

    public function getDescription(): ?string
    {
        $data = $this->getCachedData();

        if ($data === []) {
            return null;
        }

        $counts = $data['datasets'][0]['data'];
        $total = array_sum($counts);
        $shares = array_map(
            static fn (string $role, int $count): string => number_format($count, 0, ',', '.').' '.$role
                .' ('.number_format($count * 100 / $total, 1, ',', '.').'%)',
            ['học viên', 'giảng viên'],
            $counts,
        );

        return implode(' · ', $shares);
    }

    protected function getData(): array
    {
        [$start, $end] = UserReportDateRange::fromFilters($this->pageFilters ?? []);
        $totals = app(UserReportMetrics::class)->totals($start, $end);

        if ($totals['users_count'] === 0) {
            return [];
        }

        return [
            'labels' => ['Học viên', 'Giảng viên'],
            'datasets' => [[
                'label' => 'Người dùng mới',
                'data' => [$totals['students_count'], $totals['instructors_count']],
                'backgroundColor' => ['rgb(59, 130, 246)', 'rgb(168, 85, 247)'],
            ]],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
