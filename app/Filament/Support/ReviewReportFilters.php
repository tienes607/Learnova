<?php

namespace App\Filament\Support;

use Carbon\Carbon;

class ReviewReportFilters
{
    /**
     * @param  array<string, mixed>|null  $filters
     * @return array{0: Carbon|null, 1: Carbon|null, 2: int|string|null}
     */
    public static function fromFilters(?array $filters): array
    {
        $categoryId = $filters['categoryId'] ?? null;
        $period = ReportDateRange::fromFilters($filters);

        return [
            $period->start,
            $period->end,
            is_int($categoryId) || (is_string($categoryId) && ctype_digit($categoryId)) ? $categoryId : null,
        ];
    }
}
