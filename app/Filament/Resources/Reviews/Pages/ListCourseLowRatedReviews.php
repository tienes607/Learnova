<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Services\ReviewStatsMetrics;

class ListCourseLowRatedReviews extends ListCourseRatedReviews
{
    protected static ?string $title = 'Đánh giá 1–2 sao';

    protected static array $ratings = ReviewStatsMetrics::LOW_RATINGS;
}
