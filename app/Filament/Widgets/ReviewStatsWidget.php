<?php

namespace App\Filament\Widgets;

use App\Services\ReviewStatsMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ReviewStatsWidget extends StatsOverviewWidget
{
    protected ?string $heading = 'Tổng quan đánh giá';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 6;

    protected static bool $isLazy = true;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $summary = app(ReviewStatsMetrics::class)->summary();
        $totalReviews = $summary['total_reviews'];

        return [
            Stat::make('Tổng số đánh giá', number_format($totalReviews, 0, ',', '.'))
                ->description($totalReviews > 0 ? 'Đánh giá trong toàn hệ thống.' : 'Chưa có dữ liệu đánh giá.')
                ->descriptionIcon('heroicon-o-star')
                ->color('info'),

            Stat::make('Điểm đánh giá trung bình', number_format($summary['average_rating'], 1, ',', '.').' / 5 sao')
                ->description('Điểm trung bình trên thang 5 sao.')
                ->descriptionIcon('heroicon-o-chart-bar')
                ->color('warning'),
        ];
    }
}
