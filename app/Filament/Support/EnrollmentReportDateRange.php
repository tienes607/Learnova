<?php

namespace App\Filament\Support;

use App\Models\Enrollment;
use Carbon\Carbon;

class EnrollmentReportDateRange
{
    /**
     * @param  array<string, mixed>|null  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function fromFilters(?array $filters): array
    {
        return ReportDateRange::withThirtyDayDefault($filters, static fn (): ?string => Enrollment::query()->min('enrolled_at'));
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function previousPeriod(Carbon $start, Carbon $end): array
    {
        $days = self::days($start, $end);
        $previousEnd = $start->copy()->startOfDay()->subDay()->endOfDay();

        return [
            $previousEnd->copy()->subDays($days - 1)->startOfDay(),
            $previousEnd,
        ];
    }

    public static function days(Carbon $start, Carbon $end): int
    {
        return max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
    }
}
