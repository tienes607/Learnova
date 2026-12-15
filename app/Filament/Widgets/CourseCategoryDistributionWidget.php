<?php

namespace App\Filament\Widgets;

use App\Filament\Support\CourseReportMetrics;
use Filament\Widgets\Concerns\CanPoll;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class CourseCategoryDistributionWidget extends Widget
{
    use CanPoll;
    use InteractsWithPageFilters;

    protected static ?int $sort = 2;

    protected string $view = 'filament.widgets.course-category-distribution';

    /**
     * @return array{items: list<array{id: int, label: string, count: int, statuses: array<string, int>, percentage: float}>}
     */
    protected function getViewData(): array
    {
        $items = app(CourseReportMetrics::class)->categoryStatusBreakdown($this->pageFilters);
        $total = array_sum(array_column($items, 'count'));

        return [
            'items' => array_map(
                static fn (array $item): array => [
                    ...$item,
                    'percentage' => $item['count'] / $total * 100,
                ],
                $items,
            ),
        ];
    }
}
