<?php

namespace App\Filament\Support;

use Carbon\Carbon;

class EnrollmentReportDateRange
{
    /**
     * @param  array<string, mixed>|null  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function fromFilters(?array $filters): array
    {
        $end = filled($filters['endDate'] ?? null)
            ? Carbon::parse((string) $filters['endDate'])->endOfDay()
            : Carbon::now();

        $start = filled($filters['startDate'] ?? null)
            ? Carbon::parse((string) $filters['startDate'])->startOfDay()
            : match ($filters['period'] ?? '30_days') {
                '7_days' => $end->copy()->subDays(6)->startOfDay(),
                '3_months' => $end->copy()->subDays(89)->startOfDay(),
                '12_months' => $end->copy()->subDays(364)->startOfDay(),
                default => $end->copy()->subDays(29)->startOfDay(),
            };

        return [$start, $end];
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
