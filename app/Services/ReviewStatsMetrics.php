<?php

namespace App\Services;

use App\Models\Review;
use Carbon\Carbon;

class ReviewStatsMetrics
{
    /**
     * @return array{total_reviews: int, average_rating: float}
     */
    public function summary(?Carbon $start = null, ?Carbon $end = null, int|string|null $categoryId = null): array
    {
        $summary = Review::query()
            ->when($start, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end, fn ($query) => $query->where('created_at', '<=', $end))
            ->when(filled($categoryId), fn ($query) => $query->whereHas(
                'enrollment.course',
                fn ($courseQuery) => $courseQuery->where('category_id', $categoryId),
            ))
            ->selectRaw('COUNT(*) as total_reviews, AVG(rating) as average_rating')
            ->firstOrFail();

        return [
            'total_reviews' => (int) $summary->total_reviews,
            'average_rating' => round((float) ($summary->average_rating ?? 0), 1),
        ];
    }
}
