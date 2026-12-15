<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use App\Filament\Support\ReportDateRange;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class CourseCreationChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $heading = 'Khóa học mới theo tháng';

    protected ?string $maxHeight = '320px';

    protected static ?int $sort = 3;

    protected ?array $options = [
        'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        'plugins' => ['legend' => ['display' => false]],
    ];

    public function getDescription(): string
    {
        return $this->hasDateFilter()
            ? 'Số khóa học được tạo theo tháng trong khoảng đã chọn.'
            : 'Số khóa học hiện còn trong hệ thống, theo tháng tạo trong 12 tháng gần nhất.';
    }

    public function getEmptyStateHeading(): string
    {
        return $this->hasDateFilter()
            ? 'Chưa có khóa học mới trong khoảng đã chọn.'
            : 'Chưa có khóa học mới trong 12 tháng gần nhất.';
    }

    protected function getData(): array
    {
        $trend = app(CourseReportMetrics::class)->monthlyCreations($this->pageFilters);

        if (array_sum($trend['counts']) === 0) {
            return [];
        }

        return [
            'labels' => $trend['labels'],
            'datasets' => [[
                'label' => 'Khóa học mới',
                'data' => $trend['counts'],
                'borderWidth' => 2,
            ]],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    private function hasDateFilter(): bool
    {
        return ReportDateRange::isAllTime($this->pageFilters)
            || filled($this->pageFilters['startDate'] ?? null)
            || filled($this->pageFilters['endDate'] ?? null);
    }
}
