<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CourseStatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 0;

    protected int|array|null $columns = [
        'sm' => 2,
        'lg' => 3,
    ];

    /**
     * @return list<Stat>
     */
    protected function getStats(): array
    {
        $metrics = app(CourseReportMetrics::class);
        $distribution = $metrics->statusDistribution($this->pageFilters);
        $counts = array_combine($distribution['labels'], $distribution['counts']);
        $total = array_sum($counts);
        $publishedShare = $total > 0 ? $counts['Đã xuất bản'] / $total * 100 : 0;

        return [
            Stat::make('Tổng số khóa học', number_format($total, 0, ',', '.')),
            Stat::make('Đã xuất bản', number_format($counts['Đã xuất bản'], 0, ',', '.'))
                ->description(number_format($publishedShare, 1, ',', '.').'% tổng số khóa học')
                ->color('success'),
            Stat::make('Chờ duyệt', number_format($counts['Chờ duyệt'], 0, ',', '.')),
            Stat::make('Nháp', number_format($counts['Nháp'], 0, ',', '.')),
            Stat::make('Đã gỡ', number_format($counts['Đã gỡ'], 0, ',', '.')),
            Stat::make('Danh mục có khóa học', number_format($metrics->categoryCount($this->pageFilters), 0, ',', '.')),
        ];
    }
}
