<?php

namespace App\Filament\Support;

use Carbon\Carbon;

class RevenueReportDateRange
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function fromFilters(array $filters): array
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

    public static function grouping(Carbon $start, Carbon $end): string
    {
        $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;

        return match (true) {
            $days > 180 => 'month',
            $days > 45 => 'week',
            default => 'day',
        };
    }
}
