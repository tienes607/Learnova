<?php

namespace App\Filament\Widgets;

use App\Models\Review;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ReviewStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 6;

    protected static bool $isLazy = true;

    protected function getStats(): array
    {
        $totalReviews = Review::query()->whereNull('deleted_at')->count();
        $avgRating = round(Review::query()->whereNull('deleted_at')->avg('rating') ?? 0, 1);

        return [
            Stat::make('Tổng Đánh giá', number_format($totalReviews))
                ->descriptionIcon('heroicon-o-star')
                ->color('info'),

            Stat::make('Rating Trung bình (★)', $avgRating)
                ->descriptionIcon('heroicon-o-chart-bar')
                ->color('warning'),
        ];
    }
}
