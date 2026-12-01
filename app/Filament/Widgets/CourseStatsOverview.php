<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CourseStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected int|array|null $columns = [
        'sm' => 2,
        'lg' => 3,
        'xl' => 5,
    ];

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $distribution = app(CourseReportMetrics::class)->statusDistribution();
        $counts = array_combine($distribution['labels'], $distribution['counts']);

        return [
            Stat::make('Tổng số khóa học', number_format(array_sum($counts), 0, ',', '.')),
            Stat::make('Đã xuất bản', number_format($counts['Đã xuất bản'], 0, ',', '.')),
            Stat::make('Chờ duyệt', number_format($counts['Chờ duyệt'], 0, ',', '.')),
            Stat::make('Nháp', number_format($counts['Nháp'], 0, ',', '.')),
            Stat::make('Đã gỡ', number_format($counts['Đã gỡ'], 0, ',', '.')),
        ];
    }
}
