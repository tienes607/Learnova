<?php

namespace App\Filament\Widgets;

use App\Filament\Support\ReviewReportFilters;
use App\Services\ReviewStatsMetrics;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\HtmlString;

class ReviewStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|array|null $columns = ['@sm' => 2, '@3xl' => 4];

    protected static ?int $sort = 6;

    /**
     * @var array{total_reviews: int, average_rating: float, rating_counts: array<int, int>}|null
     */
    protected ?array $report = null;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getSectionContentComponent(),
            View::make('filament.widgets.review-stats-distribution')
                ->viewData(fn (): array => [
                    'report' => $this->getReport(),
                    'hasFilters' => (bool) array_filter(ReviewReportFilters::fromFilters($this->pageFilters)),
                ]),
        ]);
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $report = $this->getReport();
        $totalReviews = number_format($report['total_reviews'], 0, ',', '.');
        $averageRating = number_format($report['average_rating'], 1, ',', '.');
        $unitClasses = 'whitespace-nowrap text-sm font-medium text-gray-500 dark:text-gray-400';

        $stats = [
            Stat::make('Tổng số đánh giá', new HtmlString("{$totalReviews} <span class=\"{$unitClasses}\">lượt</span>")),
            Stat::make('Điểm đánh giá trung bình', new HtmlString("{$averageRating} <span class=\"{$unitClasses}\">/ 5 sao</span>"))
                ->icon(Heroicon::OutlinedStar),
        ];

        foreach ([
            'Đánh giá 1–2 sao' => $report['rating_counts'][1] + $report['rating_counts'][2],
            'Đánh giá 5 sao' => $report['rating_counts'][5],
        ] as $label => $count) {
            $description = $report['total_reviews'] > 0
                ? number_format($count / $report['total_reviews'] * 100, 1, ',', '.').'% tổng số đánh giá'
                : null;
            $stats[] = Stat::make($label, new HtmlString(number_format($count, 0, ',', '.')." <span class=\"{$unitClasses}\">lượt</span>"))
                ->description($description);
        }

        return $stats;
    }

    /**
     * @return array{total_reviews: int, average_rating: float, rating_counts: array<int, int>}
     */
    protected function getReport(): array
    {
        return $this->report ??= app(ReviewStatsMetrics::class)->report(...ReviewReportFilters::fromFilters($this->pageFilters));
    }
}
