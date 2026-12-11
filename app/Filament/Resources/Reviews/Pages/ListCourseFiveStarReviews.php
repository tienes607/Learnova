<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Services\ReviewStatsMetrics;

class ListCourseFiveStarReviews extends ListCourseRatedReviews
{
    protected static ?string $title = 'Đánh giá 5 sao';

    protected static array $ratings = ReviewStatsMetrics::FIVE_STAR_RATINGS;
}
